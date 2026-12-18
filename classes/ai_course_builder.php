<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Moodle AI integration (Core AI + YachAI) and syllabus-to-course builder.
 *
 * @package    local_coursedesignfree
 * @copyright  2026 Carlos Zevallos
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_coursedesignfree;

use context_course;
use context_user;
use core_component;
use core_text;
use moodle_exception;
use stdClass;

/**
 * Detects active Moodle AI engines (Core AI or YachAI) and builds complete courses from syllabi.
 */
class ai_course_builder {
    /** @var int Maximum syllabus characters retained for parsing. */
    public const MAX_SYLLABUS_CHARS = 120000;

    /** @var int Maximum characters sent to a single Core AI prompt. */
    public const MAX_AI_PROMPT_CHARS = 28000;

    /** @var string CSS marker class for the AI verification warning notice. */
    public const AI_NOTICE_MARKER = 'local-cdf-ai-verify-notice';

    /**
     * Checks whether Moodle Core AI has at least one enabled and configured provider
     * capable of running the generate_text action.
     *
     * @return bool
     */
    public static function is_core_ai_available(): bool {
        global $DB;

        if (!class_exists('\core_ai\manager') || !class_exists('\core_ai\aiactions\generate_text')) {
            return false;
        }

        try {
            $manager = class_exists('\core\di')
                ? \core\di::get(\core_ai\manager::class)
                : new \core_ai\manager($DB);
            $providers = $manager->get_providers_for_actions([\core_ai\aiactions\generate_text::class], true);
            return !empty($providers[\core_ai\aiactions\generate_text::class]);
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Checks whether YachAI (local_yachai) is installed and configured on the Moodle site.
     *
     * @param stdClass|null $course Optional course record to verify course-level block list.
     * @return bool
     */
    public static function is_yachai_available(?stdClass $course = null): bool {
        $dir = core_component::get_plugin_directory('local', 'yachai');
        if ($dir === null || !is_dir($dir)) {
            return false;
        }

        $apiurl = trim((string) get_config('local_yachai', 'apiurl'));
        $apikey = trim((string) get_config('local_yachai', 'apikey'));
        if ($apiurl === '' || $apikey === '') {
            return false;
        }

        if ($course !== null && !empty($course->id)) {
            $blockedraw = trim((string) get_config('local_yachai', 'visibility_blockedcourses'));
            if ($blockedraw !== '') {
                $blockedids = array_filter(array_map('trim', explode(',', $blockedraw)));
                if (in_array((string) $course->id, $blockedids, true)) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * Returns the active AI engine identifier ('core_ai', 'yachai', or 'none').
     *
     * @param stdClass|null $course Optional course record.
     * @return string
     */
    public static function get_active_ai_engine(?stdClass $course = null): string {
        if (self::is_core_ai_available()) {
            return 'core_ai';
        }
        if (self::is_yachai_available($course)) {
            return 'yachai';
        }
        return 'none';
    }

    /**
     * Returns true when either Moodle Core AI or YachAI (local_yachai) is active.
     *
     * @param stdClass|null $course Optional course record.
     * @return bool
     */
    public static function is_ai_available(?stdClass $course = null): bool {
        return self::get_active_ai_engine($course) !== 'none';
    }

    /**
     * Extracts readable text from the first syllabus file stored in a draft area.
     *
     * @param int $draftitemid User draft item ID for the syllabus filemanager.
     * @return array{text: string, filename: string}
     */
    public static function extract_syllabus_text_from_draft(int $draftitemid): array {
        global $USER;

        if ($draftitemid <= 0 || empty($USER->id)) {
            throw new moodle_exception('errorsyllabusrequired', 'local_coursedesignfree');
        }

        $fs = get_file_storage();
        $usercontext = context_user::instance($USER->id);
        $files = $fs->get_area_files($usercontext->id, 'user', 'draft', $draftitemid, 'id', false);
        if (empty($files)) {
            throw new moodle_exception('errorsyllabusrequired', 'local_coursedesignfree');
        }

        return self::extract_syllabus_text_from_stored_file(reset($files));
    }

    /**
     * Extracts normalized syllabus plain text from any Moodle stored_file (draft or resource).
     *
     * @param \stored_file $file Stored syllabus file.
     * @return array{text: string, filename: string}
     */
    public static function extract_syllabus_text_from_stored_file(\stored_file $file): array {
        $filename = (string) $file->get_filename();
        $ext = core_text::strtolower((string) pathinfo($filename, PATHINFO_EXTENSION));
        $tmpfile = $file->copy_content_to_temp('local_cdf_ai_');

        try {
            $text = self::extract_text_from_file($tmpfile, $ext);
        } finally {
            if ($tmpfile && file_exists($tmpfile)) {
                @unlink($tmpfile);
            }
        }

        $text = trim((string) preg_replace("/\r\n|\r/", "\n", $text));
        $text = trim((string) preg_replace("/[ \t]{2,}/", ' ', $text));
        $text = trim((string) preg_replace("/\n{3,}/", "\n\n", $text));

        if (core_text::strlen($text) < 40) {
            throw new moodle_exception('erroraisyllabustextempty', 'local_coursedesignfree');
        }

        if (core_text::strlen($text) > self::MAX_SYLLABUS_CHARS) {
            $text = core_text::substr($text, 0, self::MAX_SYLLABUS_CHARS);
        }

        return [
            'text' => $text,
            'filename' => $filename,
        ];
    }

    /**
     * Extracts only the justified Sumilla HTML from raw syllabus text (without footer or extra fluff).
     *
     * @param string $fulltext Extracted syllabus text.
     * @return string Clean justified Sumilla HTML, or empty string if no Sumilla section was found.
     */
    public static function extract_sumilla_html_from_text(string $fulltext): string {
        $pat = '/II\.\s*SUMILLA\s*[:.]?\s*(.{20,3500}?)'
            . '(?=\s*(?:\r?\n|\s)\s*(?:III+\s*\.|3\s*\.|COMPETENCIAS)\b|$)/isu';
        if (!preg_match($pat, $fulltext, $m)) {
            return '';
        }
        $sumilla = trim((string) preg_replace('/[ \t]{2,}/', ' ', $m[1]));
        $sumilla = (string) preg_replace(
            '/(?:\s*(?:III|IV|V)+\s*\.\s*(?:COMPETENCIAS|PLANEACI[OÓ]N).*|\s+(?:III|IV)\.?|\s+3\.1\.\s*Competencias.*)$/isu',
            '',
            $sumilla
        );
        $sumilla = trim($sumilla);
        if ($sumilla === '') {
            return '';
        }
        $sumillahtml = self::format_justified_paragraphs(core_text::substr($sumilla, 0, 2200));
        if ($sumillahtml === '') {
            return '';
        }
        return '<div class="local-cdf-welcome-sumilla" style="text-align: justify;">'
            . $sumillahtml
            . '</div>';
    }

    /**
     * Extracts plain text from an uploaded syllabus temp file based on extension.
     *
     * @param string $filepath Temporary local file path.
     * @param string $ext Lowercase file extension.
     * @return string
     */
    protected static function extract_text_from_file(string $filepath, string $ext): string {
        if ($filepath === '' || !is_readable($filepath)) {
            return '';
        }

        if ($ext === 'docx') {
            return self::extract_docx_text($filepath);
        }

        if ($ext === 'pdf') {
            return self::extract_pdf_text($filepath);
        }

        $raw = (string) file_get_contents($filepath);
        if ($ext === 'html' || $ext === 'htm' || $ext === 'xml') {
            return html_entity_decode(strip_tags($raw), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        if (!mb_check_encoding($raw, 'UTF-8')) {
            $converted = @mb_convert_encoding($raw, 'UTF-8', 'ISO-8859-1,Windows-1252,UTF-8');
            if ($converted !== false) {
                $raw = $converted;
            }
        }

        return $raw;
    }

    /**
     * Extracts text from a .docx Word file using ZipArchive and DOMDocument.
     *
     * @param string $filepath Local .docx path.
     * @return string
     */
    protected static function extract_docx_text(string $filepath): string {
        if (!class_exists('\ZipArchive')) {
            return '';
        }

        $zip = new \ZipArchive();
        if ($zip->open($filepath) !== true) {
            return '';
        }

        $xml = $zip->getFromName('word/document.xml');
        $zip->close();
        if ($xml === false || $xml === '') {
            return '';
        }

        if (!class_exists('\DOMDocument')) {
            return strip_tags(str_replace('</w:p>', "\n", $xml));
        }

        $dom = new \DOMDocument();
        $prev = libxml_use_internal_errors(true);
        $loaded = $dom->loadXML($xml);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        if (!$loaded) {
            return strip_tags(str_replace('</w:p>', "\n", $xml));
        }

        $lines = [];
        $paragraphs = $dom->getElementsByTagName('p');
        foreach ($paragraphs as $p) {
            $buf = '';
            foreach ($p->getElementsByTagName('t') as $t) {
                $buf .= $t->textContent;
            }
            $buf = trim($buf);
            if ($buf !== '') {
                $lines[] = $buf;
            }
        }

        return implode("\n", $lines);
    }

    /**
     * Extracts text from a PDF using pdftotext when available, or baseline-aware PHP PDF stream parsing.
     *
     * @param string $filepath Local .pdf path.
     * @return string
     */
    protected static function extract_pdf_text(string $filepath): string {
        $raw = (string) file_get_contents($filepath);
        if ($raw === '') {
            return '';
        }

        $decompressed = [];
        $cmap = [];
        if (preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $raw, $matches)) {
            foreach ($matches[1] as $streamdata) {
                $decoded = @gzuncompress($streamdata);
                if ($decoded === false) {
                    $decoded = @gzinflate($streamdata);
                }
                if ($decoded === false) {
                    $decoded = $streamdata;
                }
                if (strpos($decoded, 'beginbfchar') !== false || strpos($decoded, 'beginbfrange') !== false) {
                    $cmap = self::parse_pdf_tounicode_cmap($decoded, $cmap);
                }
                $decompressed[] = $decoded;
            }
        }

        $chunks = [];
        foreach ($decompressed as $decoded) {
            if (strpos($decoded, 'BT') !== false && (strpos($decoded, 'Tj') !== false || strpos($decoded, 'TJ') !== false)) {
                $extracted = self::parse_pdf_text_operators($decoded, $cmap);
                if ($extracted !== '') {
                    $chunks[] = $extracted;
                }
            }
        }

        return implode("\n", $chunks);
    }

    /**
     * Extracts glyph-to-UTF8 mappings from ToUnicode CMap PDF streams.
     *
     * @param string $content Decompressed CMap stream.
     * @param array $cmap Existing map to merge into.
     * @return array
     */
    protected static function parse_pdf_tounicode_cmap(string $content, array $cmap): array {
        if (preg_match_all('/beginbfchar(.*?)endbfchar/s', $content, $blocks)) {
            foreach ($blocks[1] as $block) {
                if (preg_match_all('/<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]+)>/', $block, $pairs, PREG_SET_ORDER)) {
                    foreach ($pairs as $pair) {
                        $src = strtoupper($pair[1]);
                        $dst = self::hex_utf16_to_utf8($pair[2]);
                        if ($dst !== '') {
                            $cmap[$src] = $dst;
                        }
                    }
                }
            }
        }

        if (preg_match_all('/beginbfrange(.*?)endbfrange/s', $content, $rblocks)) {
            foreach ($rblocks[1] as $block) {
                $pat = '/<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]+)>/';
                if (preg_match_all($pat, $block, $ranges, PREG_SET_ORDER)) {
                    foreach ($ranges as $r) {
                        $start = hexdec($r[1]);
                        $end = hexdec($r[2]);
                        $target = hexdec($r[3]);
                        $hexlen = strlen($r[1]);
                        if (($end - $start) > 256) {
                            continue;
                        }
                        for ($code = $start; $code <= $end; $code++) {
                            $srchex = strtoupper(str_pad(dechex($code), $hexlen, '0', STR_PAD_LEFT));
                            $dsthex = strtoupper(str_pad(dechex($target + ($code - $start)), 4, '0', STR_PAD_LEFT));
                            $dst = self::hex_utf16_to_utf8($dsthex);
                            if ($dst !== '') {
                                $cmap[$srchex] = $dst;
                            }
                        }
                    }
                }
            }
        }

        return $cmap;
    }

    /**
     * Converts a UTF-16BE hex sequence to UTF-8.
     *
     * @param string $hex Hexadecimal bytes.
     * @return string
     */
    protected static function hex_utf16_to_utf8(string $hex): string {
        if (strlen($hex) % 2 !== 0) {
            $hex = '0' . $hex;
        }
        $bin = @hex2bin($hex);
        if ($bin === false || $bin === '') {
            return '';
        }
        if (strlen($bin) >= 2) {
            $utf = @mb_convert_encoding($bin, 'UTF-8', 'UTF-16BE');
            return $utf !== false ? $utf : '';
        }
        return ord($bin) >= 32 ? $bin : '';
    }

    /**
     * Reconstructs readable lines and merged table cells from PDF BT..ET blocks using X/Y coordinates.
     *
     * @param string $content Uncompressed PDF content stream.
     * @param array $cmap Optional ToUnicode CMap dictionary.
     * @return string
     */
    protected static function parse_pdf_text_operators(string $content, array $cmap = []): string {
        if (!preg_match_all('/BT(.*?)ET/s', $content, $blocks)) {
            return '';
        }

        $lines = [];
        $currentline = '';
        $linex = 0.0;
        $linefont = '';
        $linefs = 9.96;
        $prevy = null;
        $curx = 0.0;
        $curfont = '';
        $curfs = 9.96;

        $estimatewidth = static function (string $utf8, float $fs): float {
            $len = mb_strlen($utf8, 'UTF-8');
            if ($len === 0) {
                return 0.0;
            }
            $w = 0.0;
            for ($i = 0; $i < $len; $i++) {
                $ch = mb_substr($utf8, $i, 1, 'UTF-8');
                if ($ch === ' ') {
                    $w += $fs * 0.28;
                } else if (strpos("ilItfjr.,;:'\"!|()[]", $ch) !== false) {
                    $w += $fs * 0.27;
                } else if (strpos("mwMW@", $ch) !== false) {
                    $w += $fs * 0.78;
                } else if ($ch >= 'A' && $ch <= 'Z') {
                    $w += $fs * 0.62;
                } else {
                    $w += $fs * 0.49;
                }
            }
            return $w;
        };

        $flushline = static function () use (
            &$lines,
            &$currentline,
            &$linex,
            &$prevy,
            &$linefont,
            &$linefs
        ): void {
            $trimmed = trim((string) preg_replace('/[ \t]{2,}/', ' ', $currentline));
            if ($trimmed !== '') {
                $lines[] = [
                    'x' => $linex,
                    'y' => $prevy ?? 0.0,
                    'font' => $linefont,
                    'fs' => $linefs,
                    'text' => $trimmed,
                ];
            }
            $currentline = '';
        };

        $appendfragment = static function (
            string $frag,
            float $fs,
            float $kernadvance
        ) use (&$currentline, &$curx, $estimatewidth): void {
            if ($frag === '') {
                $curx += $kernadvance;
                return;
            }
            $currentline .= $frag;
            $curx += $estimatewidth($frag, $fs) + $kernadvance;
        };

        $oppattern = '/'
            . '(\/F[0-9A-Za-z_]+)\s+([0-9.]+)\s+Tf'
            . '|([\-0-9.]+)\s+([\-0-9.]+)\s+([\-0-9.]+)\s+([\-0-9.]+)\s+([\-0-9.]+)\s+([\-0-9.]+)\s+Tm'
            . '|([\-0-9.]+)\s+([\-0-9.]+)\s+T[dD]'
            . '|\bT\*'
            . '|\(((?:\\\\.|[^\\\\()])*)\)\s*[\'"]?Tj'
            . '|<([0-9A-Fa-f]+)>\s*Tj'
            . '|\[(.*?)\]\s*TJ'
            . '/s';

        foreach ($blocks[1] as $block) {
            if (!preg_match_all($oppattern, $block, $ops, PREG_SET_ORDER)) {
                continue;
            }

            foreach ($ops as $op) {
                if (isset($op[1]) && $op[1] !== '') {
                    $curfont = $op[1];
                    $fsval = (float) ($op[2] ?? 9.96);
                    if ($fsval > 1.0 && $fsval < 72.0) {
                        $curfs = $fsval;
                    }
                    if ($currentline === '') {
                        $linefont = $curfont;
                        $linefs = $curfs;
                    }
                } else if (isset($op[8]) && $op[8] !== '') {
                    $newx = (float) $op[7];
                    $newy = (float) $op[8];
                    if ($prevy !== null && abs($newy - $prevy) > 2.5) {
                        $flushline();
                    }
                    if ($currentline === '') {
                        $linex = $newx;
                        $linefont = $curfont;
                        $linefs = $curfs;
                    } else if (($newx - $curx) > ($curfs * 0.22) && !str_ends_with($currentline, ' ')) {
                        $currentline .= ' ';
                    }
                    $curx = $newx;
                    $prevy = $newy;
                } else if (isset($op[10]) && $op[10] !== '') {
                    $dx = (float) $op[9];
                    $dy = (float) $op[10];
                    if (abs($dy) > 2.0) {
                        $flushline();
                    }
                    if ($currentline === '') {
                        $linex = ($prevy !== null) ? ($linex + $dx) : $dx;
                        $linefont = $curfont;
                        $linefs = $curfs;
                    } else if ($dx > ($curfs * 0.22) && !str_ends_with($currentline, ' ')) {
                        $currentline .= ' ';
                    }
                    $curx += $dx;
                    if ($prevy !== null) {
                        $prevy += $dy;
                    }
                } else if (strpos($op[0], 'T*') !== false) {
                    $flushline();
                } else if (isset($op[11]) && $op[11] !== '') {
                    $appendfragment(self::unescape_pdf_string($op[11]), $curfs, 0.0);
                } else if (isset($op[12]) && $op[12] !== '') {
                    $appendfragment(self::decode_pdf_hex_string($op[12], $cmap), $curfs, 0.0);
                } else if (isset($op[13]) && $op[13] !== '') {
                    [$frag, $kernpts] = self::decode_pdf_tj_array($op[13], $cmap, $curfs);
                    $appendfragment($frag, $curfs, $kernpts);
                }
            }
        }

        $flushline();

        // Rejoin wrapped soft line breaks inside the same table cell / paragraph cleanly.
        $merged = [];
        $headpat = '/^(?:I+|V|VI+|VII+|VIII+|IX|X|XI|XII)\.\s|'
            . '^(?:SEMANA|SESI[OÓ]N|UNIDAD|M[OÓ]DULO|DESEMPE[ÑN]OS|PRODUCTOS|'
            . 'INVESTIGACI[OÓ]N|RESPONSABILIDAD|BIBLIOGRAF|RECURSOS|\d+\s*[°º]|\d+\.\d+\.)\b/iu';

        foreach ($lines as $entry) {
            if (empty($merged)) {
                $merged[] = $entry;
                continue;
            }
            $lastidx = count($merged) - 1;
            $prev = $merged[$lastidx];
            $ystep = $prev['y'] - $entry['y'];
            $samecol = abs($entry['x'] - $prev['x']) <= 14.0;
            $samefont = ($entry['font'] === '' || $prev['font'] === '' || $entry['font'] === $prev['font']);
            $wrappedstep = ($ystep > 2.5 && $ystep <= max(16.5, $prev['fs'] * 1.9));
            $prevcomplete = (bool) preg_match('/[.?!:]$/u', $prev['text']);
            $nextheading = (bool) preg_match($headpat, $entry['text']);

            if ($samecol && $samefont && $wrappedstep && !$prevcomplete && !$nextheading) {
                if (preg_match('/[^\s]-$/u', $prev['text']) && preg_match('/^[a-záéíóúñ]/u', $entry['text'])) {
                    $merged[$lastidx]['text'] = substr($prev['text'], 0, -1) . $entry['text'];
                } else {
                    $merged[$lastidx]['text'] = $prev['text'] . ' ' . $entry['text'];
                }
                $merged[$lastidx]['y'] = $entry['y'];
            } else {
                $merged[] = $entry;
            }
        }

        $out = [];
        foreach ($merged as $m) {
            $out[] = self::fix_pdf_word_splits($m['text']);
        }
        return implode("\n", $out);
    }

    /**
     * Repairs common PDF CMap/kerning word splits inside extracted Spanish syllabus text.
     *
     * @param string $text Extracted line.
     * @return string
     */
    protected static function fix_pdf_word_splits(string $text): string {
        $text = trim((string) preg_replace('/[ \t]{2,}/', ' ', $text));
        $replacements = [
            '/\bidentifica\s+ci[oó]n\b/iu' => 'identificación',
            '/\borganiza\s+ci[oó]n\b/iu' => 'organización',
            '/\bestimaci\s+[oó]n\b/iu' => 'estimación',
            '/\bmuestr\s+eo\b/iu' => 'muestreo',
            '/\br\s+edacci[oó]n\b/iu' => 'redacción',
            '/\b([a-záéíóúñ]{4,})\s+(ci[oó]n|ciones|miento|mientos)\b/iu' => '$1$2',
            '/\bIII\.(COMPETENCIAS)\b/iu' => 'III. $1',
            '/\bIV\.(PLANEACI[OÓ]N)\b/iu' => 'IV. $1',
        ];
        foreach ($replacements as $pat => $rep) {
            $text = (string) preg_replace($pat, $rep, $text);
        }
        return $text;
    }

    /**
     * Decodes a PDF TJ array containing literal strings, hex glyphs, and kerning numbers.
     *
     * @param string $inner Inner contents of [...] TJ.
     * @param array $cmap ToUnicode CMap lookup.
     * @param float $fontsize Current font size in points.
     * @return array{0: string, 1: float} [decoded_text, kerning_advance_pts]
     */
    protected static function decode_pdf_tj_array(string $inner, array $cmap, float $fontsize = 9.96): array {
        $buf = '';
        $kernpts = 0.0;
        $pattern = '/\(((?:\\\\.|[^\\\\()])*)\)|<([0-9A-Fa-f]+)>|(-?\d+(?:\.\d+)?)/s';
        if (preg_match_all($pattern, $inner, $parts, PREG_SET_ORDER)) {
            foreach ($parts as $p) {
                if (isset($p[1]) && $p[1] !== '') {
                    $buf .= self::unescape_pdf_string($p[1]);
                } else if (isset($p[2]) && $p[2] !== '') {
                    $buf .= self::decode_pdf_hex_string($p[2], $cmap);
                } else if (isset($p[3]) && $p[3] !== '') {
                    $val = (float) $p[3];
                    $kernpts += (-$val / 1000.0) * $fontsize;
                    if ($val < -450 && $buf !== '' && !str_ends_with($buf, ' ')) {
                        $buf .= ' ';
                    }
                }
            }
        }
        return [$buf, $kernpts];
    }

    /**
     * Decodes a hexadecimal PDF string using CMap glyphs when present, or UTF-16BE / Latin fallback.
     *
     * @param string $hex Hex string inside <...>.
     * @param array $cmap CMap dictionary.
     * @return string
     */
    protected static function decode_pdf_hex_string(string $hex, array $cmap): string {
        $hex = strtoupper(trim($hex));
        if ($hex === '') {
            return '';
        }

        if (!empty($cmap)) {
            $samplekey = (string) array_key_first($cmap);
            $steplen = max(2, strlen($samplekey));
            if (strlen($hex) >= $steplen && strlen($hex) % $steplen === 0) {
                $out = '';
                $matched = 0;
                $chunks = str_split($hex, $steplen);
                foreach ($chunks as $code) {
                    if (isset($cmap[$code])) {
                        $out .= $cmap[$code];
                        $matched++;
                    }
                }
                if ($matched > 0) {
                    return $out;
                }
            }
        }

        $bin = @hex2bin(strlen($hex) % 2 === 0 ? $hex : '0' . $hex);
        if ($bin === false) {
            return '';
        }
        if (strncmp($bin, "\xFE\xFF", 2) === 0) {
            $utf = @mb_convert_encoding(substr($bin, 2), 'UTF-8', 'UTF-16BE');
            return $utf !== false ? $utf : '';
        }
        return (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $bin);
    }

    /**
     * Decodes basic escape sequences and UTF-16BE markers inside PDF literal strings.
     *
     * @param string $str Raw PDF literal contents.
     * @return string
     */
    protected static function unescape_pdf_string(string $str): string {
        $str = strtr($str, [
            '\\n' => "\n",
            '\\r' => "\r",
            '\\t' => "\t",
            '\\(' => '(',
            '\\)' => ')',
            '\\\\' => '\\',
        ]);
        if (strncmp($str, "\xFE\xFF", 2) === 0) {
            $utf = @mb_convert_encoding(substr($str, 2), 'UTF-8', 'UTF-16BE');
            return $utf !== false ? $utf : '';
        }
        if (!mb_check_encoding($str, 'UTF-8')) {
            $utf = @mb_convert_encoding($str, 'UTF-8', 'Windows-1252');
            return $utf !== false ? $utf : '';
        }
        return $str;
    }

    /**
     * Parses syllabus text into a complete course blueprint including General metadata,
     * Methodology/Evaluation/Bibliography page, all Weeks/Units, Study Guides, Forums, Tasks,
     * and PowerPoint slide decks.
     *
     * @param stdClass $course Course record.
     * @param string $syllabustext Extracted syllabus plain text.
     * @param string $preferredformat Preferred fallback format ('weeks' or 'units').
     * @return array Complete course blueprint.
     */
    public static function parse_syllabus_to_yachai_plan(
        stdClass $course,
        string $syllabustext,
        string $preferredformat = template_manager::STRUCTURE_WEEKS
    ): array {
        $coursename = format_string($course->fullname);
        $cleanlines = self::normalize_syllabus_lines($syllabustext);

        $units = self::extract_syllabus_units($cleanlines);
        $weeks = self::extract_syllabus_weeks($cleanlines, $units);
        $teachername = self::detect_welcome_teacher_name($course, $syllabustext);
        $metadata = self::extract_syllabus_metadata($cleanlines, $syllabustext, $coursename, $teachername);

        $useweeks = false;
        if (count($weeks) >= 4) {
            $chosen = $weeks;
            $useweeks = true;
        } else if (count($units) >= 2) {
            $chosen = self::units_to_section_items($units);
            $useweeks = false;
        } else {
            $chosen = self::build_fallback_syllabus_items($cleanlines, $preferredformat);
            $useweeks = ($preferredformat === template_manager::STRUCTURE_WEEKS);
        }

        if (count($chosen) > 20) {
            $chosen = array_slice($chosen, 0, 20);
        }

        $sections = [];
        $unitcount = count($units);
        $totalitems = count($chosen);

        foreach (array_values($chosen) as $idx => $item) {
            $secnum = $idx + 1;
            $prefix = $useweeks
                ? get_string('weeklabel', 'local_coursedesignfree', $secnum)
                : get_string('unitlabel', 'local_coursedesignfree', $secnum);
            $rawtopic = trim((string) ($item['title'] ?? ''));
            $secname = ($rawtopic !== '' && stripos($rawtopic, 'semana') !== 0 && stripos($rawtopic, 'unidad') !== 0)
                ? "{$prefix}: {$rawtopic}"
                : ($rawtopic !== '' ? $rawtopic : $prefix);
            $secname = core_text::substr($secname, 0, 240);

            $unitinfo = (string) ($item['unit'] ?? '');
            $unitproduct = (string) ($item['product'] ?? '');
            $strategy = (string) ($item['strategy'] ?? '');
            $topics = is_array($item['topics'] ?? null) ? $item['topics'] : [];
            $biblio = (string) ($item['bibliography'] ?? $metadata['bibliography']);
            $resourcesnote = (string) ($item['resources'] ?? '');

            $summaryhtml = self::build_section_summary_html($unitinfo, $strategy, $topics, $unitproduct);
            $activities = self::build_section_activities_plan(
                $coursename,
                $secnum,
                $prefix,
                $totalitems,
                $secname,
                $unitinfo,
                $strategy,
                $topics,
                $unitproduct,
                $resourcesnote,
                $biblio,
                $metadata,
                $item['is_unit_start'] ?? ($secnum === 1),
                $item['is_unit_end'] ?? ($secnum === $totalitems || ($unitcount > 0 && $secnum % 4 === 0))
            );

            $topicexcerpt = core_text::substr(implode("\n", array_slice($topics, 0, 12)), 0, 900);
            $prodclause = $unitproduct !== ''
                ? get_string('aiprompt_product', 'local_coursedesignfree', $unitproduct)
                : '';
            $prompt = get_string('aiprompt_template', 'local_coursedesignfree', (object) [
                'course' => $coursename,
                'section' => $secname,
                'unit' => $unitinfo !== '' ? " ({$unitinfo})" : '',
                'topics' => $topicexcerpt !== '' ? $topicexcerpt : $secname,
                'product' => $prodclause,
            ]);

            $sections[] = [
                'name' => $secname,
                'summary' => $summaryhtml,
                'prompt' => $prompt,
                'fallbackname' => get_string('aifallbackpagetitle', 'local_coursedesignfree', $secname),
                'fallbackintro' => $summaryhtml !== '' ? $summaryhtml : '<p>' . s($secname) . '</p>',
                'fallbackcontent' => self::build_study_guide_html(
                    $secname,
                    $unitinfo,
                    $strategy,
                    $topics,
                    $unitproduct,
                    $biblio
                ),
                'activities' => $activities,
                'enrich_with_yachai' => !empty($item['is_unit_start']),
            ];
        }

        return [
            'format' => $useweeks ? 'weeks' : 'topics',
            'welcome_title' => get_string('defaultwelcometitle', 'local_coursedesignfree'),
            'welcome_html' => $metadata['welcome_html'],
            'general_page' => [
                'name' => get_string('aimethodologyevaltitle', 'local_coursedesignfree'),
                'intro' => '<p>' . s(get_string('aimethodologyevalintro', 'local_coursedesignfree')) . '</p>',
                'content' => $metadata['general_page_html'],
            ],
            'sections' => $sections,
        ];
    }

    /**
     * Queries Moodle Core AI to enrich a syllabus-parsed course blueprint when Core AI is configured.
     *
     * @param stdClass $course Course record.
     * @param string $syllabustext Extracted syllabus text.
     * @param string $preferredformat Fallback structure ('weeks' or 'units').
     * @return array Normalized complete course blueprint.
     */
    public static function generate_course_plan_from_syllabus(
        stdClass $course,
        string $syllabustext,
        string $preferredformat = template_manager::STRUCTURE_WEEKS
    ): array {
        global $DB, $USER;

        if (!self::is_core_ai_available()) {
            throw new moodle_exception('erroraiunavailable', 'local_coursedesignfree');
        }

        // Always start from the full syllabus structure so every unit/week, PPT, forum and task is present.
        $baseplan = self::parse_syllabus_to_yachai_plan($course, $syllabustext, $preferredformat);

        $context = context_course::instance($course->id);
        $coursename = format_string($course->fullname);
        $promptexcerpt = core_text::substr($syllabustext, 0, self::MAX_AI_PROMPT_CHARS);

        $prompt = "You are an expert Moodle instructional designer.\n"
            . "Review the syllabus for \"{$coursename}\" and return ONLY valid raw JSON (no markdown fences) "
            . "improving the welcome message and providing concise academic enrichments per section:\n"
            . "{\n"
            . "  \"welcome_html\": \"<p>Rich HTML welcome paragraph grounded in the syllabus.</p>\",\n"
            . "  \"sections\": [\n"
            . "    {\"index\": 1, \"summary\": \"<p>Concise HTML summary</p>\", "
            . "\"bullets\": [\"Key point 1\", \"Key point 2\", \"Key point 3\"], "
            . "\"forum_prompt\": \"Thoughtful discussion prompt\", "
            . "\"task_instructions\": \"Practical task instructions\"}\n"
            . "  ]\n"
            . "}\n"
            . "Write in the same language as the syllabus. Keep all " . count($baseplan['sections']) . " sections.\n\n"
            . "SYLLABUS:\n" . $promptexcerpt;

        $manager = class_exists('\core\di')
            ? \core\di::get(\core_ai\manager::class)
            : new \core_ai\manager($DB);
        $action = new \core_ai\aiactions\generate_text($context->id, (int) $USER->id, $prompt);
        $response = $manager->process_action($action);

        if (!$response->get_success()) {
            return $baseplan;
        }

        $responsedata = $response->get_response_data();
        $rawtext = trim((string) ($responsedata['generatedcontent'] ?? ''));
        $cleaned = preg_replace('/^```(?:json)?\s*|\s*```$/im', '', $rawtext);
        $decoded = json_decode((string) $cleaned, true);
        if (!is_array($decoded)) {
            $start = strpos((string) $cleaned, '{');
            $end = strrpos((string) $cleaned, '}');
            if ($start !== false && $end !== false && $end > $start) {
                $decoded = json_decode(substr((string) $cleaned, $start, $end - $start + 1), true);
            }
        }

        if (!is_array($decoded)) {
            return $baseplan;
        }

        if (!empty($decoded['sections']) && is_array($decoded['sections'])) {
            foreach ($decoded['sections'] as $aisec) {
                $idx = (int) ($aisec['index'] ?? 0) - 1;
                if (!isset($baseplan['sections'][$idx])) {
                    continue;
                }
                if (!empty($aisec['summary'])) {
                    $baseplan['sections'][$idx]['summary'] .= '<p>' . s((string) $aisec['summary']) . '</p>';
                }
                if (!empty($aisec['bullets']) && is_array($aisec['bullets'])) {
                    foreach ($baseplan['sections'][$idx]['activities'] as &$act) {
                        if ($act['type'] === 'pptx' && !empty($act['slides'][2]['bullets'])) {
                            $act['slides'][2]['bullets'] = array_values(array_map('strval', $aisec['bullets']));
                        }
                    }
                    unset($act);
                }
                if (!empty($aisec['forum_prompt'])) {
                    foreach ($baseplan['sections'][$idx]['activities'] as &$act) {
                        if ($act['type'] === 'forum') {
                            $act['intro'] = '<p>' . s((string) $aisec['forum_prompt']) . '</p>' . $act['intro'];
                        }
                    }
                    unset($act);
                }
                if (!empty($aisec['task_instructions'])) {
                    foreach ($baseplan['sections'][$idx]['activities'] as &$act) {
                        if ($act['type'] === 'assign') {
                            $act['intro'] = '<p>' . s((string) $aisec['task_instructions']) . '</p>' . $act['intro'];
                        }
                    }
                    unset($act);
                }
            }
        }

        return $baseplan;
    }

    /**
     * Cleans extracted syllabus text lines, removing repetitive page footers/headers.
     *
     * @param string $syllabustext Raw extracted text.
     * @return string[]
     */
    protected static function normalize_syllabus_lines(string $syllabustext): array {
        $rawlines = preg_split("/\r\n|\r|\n/", $syllabustext) ?: [];
        $clean = [];
        foreach ($rawlines as $raw) {
            $line = trim((string) preg_replace('/\s{2,}/', ' ', $raw));
            if ($line === '') {
                continue;
            }
            $headerpat = '/^(?:P[aá]gina(?:\s+\d+\s*(?:de|\/)\s*\d+)?|S[IÍ]LABO\s+DE\s+CURSOS\s+POR\s+COMPETENCIAS)$/iu';
            if (preg_match($headerpat, $line)) {
                continue;
            }
            $clean[] = $line;
        }
        return $clean;
    }

    /**
     * Extracts didactic units (UNIDAD DE APRENDIZAJE I..IV, etc.) and their metadata.
     *
     * @param string[] $lines Normalized syllabus lines.
     * @return array<int, array>
     */
    protected static function extract_syllabus_units(array $lines): array {
        $unitpattern = '/^(?:UNIDAD(?:\s+DID[AÁ]CTICA|\s+DE\s+APRENDIZAJE)?\s*'
            . '(?:[IVXLCDM]+|\d+)|[IVXLCDM]+\.\s*UNIDAD\b|(?:PRIMERA|SEGUNDA|TERCERA|CUARTA|QUINTA|SEXTA)\s+UNIDAD|'
            . 'M[OÓ]DULO\s+(?:[IVXLCDM]+|\d+)|UNIT\s+\d+)\b[:.\-\s]*(.*)$/iu';
        $stoppattern = '/^(?:V+|VI+|VII+|VIII+|IX|X|XI|XII)\.\s*'
            . '(?:METODOLOG|MATRIZ|EVALUACI|COMPETENCIAS\s+DOCENTES|PERFIL|PRODUCCI[OÓ]N|BIBLIOGRAF|ANEXOS)/iu';

        $units = [];
        $current = null;
        foreach ($lines as $line) {
            if ($current !== null && preg_match($stoppattern, $line)) {
                $units[] = $current;
                $current = null;
                break;
            }
            if (preg_match($unitpattern, $line)) {
                if ($current !== null) {
                    $units[] = $current;
                }
                $current = [
                    'title' => core_text::substr($line, 0, 220),
                    'lines' => [],
                    'product' => '',
                    'bibliography' => '',
                    'resources' => '',
                ];
                continue;
            }
            if ($current !== null) {
                $current['lines'][] = $line;
                if (stripos($line, 'PRODUCTOS') !== false || stripos($line, 'EVIDENCIAS') !== false) {
                    $current['product'] = trim((string) preg_replace('/^.*?(?:PRODUCTOS|EVIDENCIAS)\)?\s*[:\-]?\s*/iu', '', $line));
                }
                if (stripos($line, 'RECURSOS:') !== false || stripos($line, 'RECURSOS ') === 0) {
                    $current['resources'] = $line;
                }
                if (stripos($line, 'BIBLIOGRAF') !== false) {
                    $current['bibliography'] = $line;
                }
            }
        }
        if ($current !== null) {
            $units[] = $current;
        }

        return $units;
    }

    /**
     * Extracts weekly rows (1° (1) ... 17° (17) or Semana 1 ... Semana 17) mapped to their parent Unit.
     *
     * @param string[] $lines Normalized syllabus lines.
     * @param array $units Previously detected didactic units.
     * @return array<int, array>
     */
    protected static function extract_syllabus_weeks(array $lines, array $units): array {
        $unitpattern = '/^(?:UNIDAD(?:\s+DID[AÁ]CTICA|\s+DE\s+APRENDIZAJE)?\s*'
            . '(?:[IVXLCDM]+|\d+)|[IVXLCDM]+\.\s*UNIDAD\b|M[OÓ]DULO\s+(?:[IVXLCDM]+|\d+))\b/iu';
        $stoppattern = '/^(?:V+|VI+|VII+|VIII+|IX|X|XI|XII)\.\s*'
            . '(?:METODOLOG|MATRIZ|EVALUACI|COMPETENCIAS\s+DOCENTES|PERFIL|PRODUCCI[OÓ]N|BIBLIOGRAF|ANEXOS)/iu';
        $weekrowpat = '/^(?:(?:SEMANA|SESI[OÓ]N|WEEK)\s*(\d{1,2})\b|(\d{1,2})\s*[°º]\s*(?:\(\s*\d{1,2}\s*\))?)\s*[:.\-\s]*(.*)$/iu';
        $unitendpat = '/^(?:PRODUCTOS\s*\(?\s*EVIDENCIAS|INVESTIGACI[OÓ]N\s+FORMATIVA|'
            . 'RESPONSABILIDAD\s+SOCIAL|BIBLIOGRAF[IÍ]A\s+DE\s+LA\s+UNIDAD)/iu';

        $weeksbynum = [];
        $currentunit = '';
        $currentweek = null;
        $inplanning = false;
        $inunitbib = false;

        foreach ($lines as $line) {
            if (preg_match('/^IV\.\s*PLANEACI[OÓ]N/iu', $line)) {
                $inplanning = true;
                $inunitbib = false;
            }
            if ($currentweek !== null && preg_match($stoppattern, $line)) {
                $weeksbynum[$currentweek['weeknum']] = $currentweek;
                $currentweek = null;
                break;
            }
            if (preg_match($unitpattern, $line)) {
                if ($currentweek !== null) {
                    $weeksbynum[$currentweek['weeknum']] = $currentweek;
                    $currentweek = null;
                }
                $currentunit = core_text::substr($line, 0, 220);
                $inplanning = true;
                $inunitbib = false;
                continue;
            }
            if (!$inplanning && empty($units)) {
                // Allow top-level Semana N headings even if IV. PLANEACIÓN wasn't titled literally.
                if (stripos($line, 'semana') === 0 || stripos($line, 'week') === 0) {
                    $inplanning = true;
                }
            }
            if (!$inplanning) {
                continue;
            }

            if (preg_match($weekrowpat, $line, $m)) {
                $wnum = (int) ($m[1] !== '' ? $m[1] : $m[2]);
                if ($wnum >= 1 && $wnum <= 20) {
                    if ($currentweek !== null) {
                        $weeksbynum[$currentweek['weeknum']] = $currentweek;
                    }
                    $inunitbib = false;
                    $rest = trim((string) $m[3]);
                    if (!isset($weeksbynum[$wnum])) {
                        $currentweek = [
                            'weeknum' => $wnum,
                            'unit' => $currentunit,
                            'lines' => $rest !== '' ? [$rest] : [],
                            'product' => '',
                            'resources' => '',
                            'bibliography' => '',
                        ];
                    } else {
                        $currentweek = $weeksbynum[$wnum];
                        if ($rest !== '') {
                            $currentweek['lines'][] = $rest;
                        }
                    }
                    continue;
                }
            }

            if ($currentweek !== null) {
                if (preg_match($unitendpat, $line)) {
                    if (stripos($line, 'PRODUCTOS') !== false) {
                        $prod = trim((string) preg_replace(
                            '/^.*?(?:PRODUCTOS|EVIDENCIAS)\)?\s*[:\-]?\s*/iu',
                            '',
                            $line
                        ));
                        $prod = trim((string) preg_replace('/^\(?EVIDENCIAS?\)?\s*[:\-]?\s*/iu', '', $prod));
                        if ($prod !== '') {
                            $currentweek['product'] = self::trim_dangling_spanish_stopword($prod);
                        }
                    } else if (stripos($line, 'BIBLIOGRAF') !== false) {
                        $inunitbib = true;
                        $bibpat = '/^.*?BIBLIOGRAF[IÍ]A(?:\s+DE\s+LA\s+UNIDAD)?\s*[:\-]?\s*/iu';
                        $bib = trim((string) preg_replace($bibpat, '', $line));
                        if ($bib !== '') {
                            $currentweek['bibliography'] = $bib;
                        }
                    }
                } else if ($inunitbib || preg_match('/^[•●▪]\s*\S+/u', $line)) {
                    $currentweek['bibliography'] = trim($currentweek['bibliography'] . "\n" . $line);
                } else if (stripos($line, 'RECURSOS') === 0) {
                    $currentweek['resources'] = $line;
                } else {
                    $currentweek['lines'][] = $line;
                }
            }
        }

        if ($currentweek !== null) {
            $weeksbynum[$currentweek['weeknum']] = $currentweek;
        }

        ksort($weeksbynum);
        if (count($weeksbynum) < 2) {
            return [];
        }

        // Fill unit product / resources metadata onto the unit's start/end weeks.
        $items = [];
        $prevunit = null;
        $weekkeys = array_keys($weeksbynum);
        $lastweekkey = end($weekkeys);

        foreach ($weeksbynum as $wnum => $wk) {
            $rawlines = array_values(array_filter($wk['lines'], static function ($l) {
                return trim($l) !== '' && !preg_match('/^(?:\d+H?|SEMANA|SESI[OÓ]N|HORAS)$/iu', trim($l));
            }));
            $stratpat = '/^(?:Presentaci[oó]n\s+del\s+S[IÍ]LABO|Exposici[oó]n|Taller|Resoluci[oó]n|'
                . 'An[aá]lisis|Estudio|Pr[aá]ctica|Foro|Debate|Evaluaci[oó]n|Examen|'
                . 'A\s+partir\s+de|Los\s+estudiantes)/iu';
            $contentlines = [];
            $strategylines = [];
            foreach ($rawlines as $rl) {
                $cleanrl = trim((string) preg_replace('/\b\d+\s*(?:HT|HP|H\.?)\b/iu', '', $rl));
                if ($cleanrl === '' || preg_match('/^(?:PARCIAL|FINAL)$/iu', $cleanrl)) {
                    continue;
                }
                if (preg_match($stratpat, $cleanrl)) {
                    $strategylines[] = $cleanrl;
                } else if (!preg_match('/^(?:PRODUCTOS|INVESTIGACI[OÓ]N|RESPONSABILIDAD|BIBLIOGRAF|RECURSOS)/iu', $cleanrl)) {
                    $contentlines[] = $cleanrl;
                }
            }

            $firsttopic = '';
            foreach ($contentlines as $cl) {
                if (core_text::strlen($cl) >= 12) {
                    $firsttopic = $cl;
                    break;
                }
            }
            if ($firsttopic === '') {
                $firsttopic = !empty($contentlines) ? $contentlines[0] : ($strategylines[0] ?? ($rawlines[0] ?? ''));
            }
            $firstclean = trim((string) preg_replace('/\b\d+\s*(?:HT|HP|H\.?)\b/iu', '', $firsttopic));
            $sentparts = preg_split('/\s*[.;]\s+/', $firstclean);
            if (!empty($sentparts[0]) && core_text::strlen($sentparts[0]) >= 18 && core_text::strlen($sentparts[0]) <= 120) {
                $firstclean = trim($sentparts[0]);
            }
            $title = self::safe_truncate_words($firstclean, 120);
            $strategy = !empty($strategylines) ? implode(' ', array_slice($strategylines, 0, 2)) : '';
            $orderedtopics = !empty($contentlines) ? array_merge($contentlines, $strategylines) : $rawlines;

            $unitproduct = $wk['product'];
            $unitbib = $wk['bibliography'];
            $unitres = $wk['resources'];
            foreach ($units as $u) {
                if ($wk['unit'] !== '' && $u['title'] === $wk['unit']) {
                    if ($unitproduct === '' && $u['product'] !== '') {
                        $unitproduct = $u['product'];
                    }
                    if ($unitbib === '' && $u['bibliography'] !== '') {
                        $unitbib = $u['bibliography'];
                    }
                    if ($unitres === '' && $u['resources'] !== '') {
                        $unitres = $u['resources'];
                    }
                }
            }

            $isunitstart = ($wk['unit'] !== '' && $wk['unit'] !== $prevunit) || ($wnum === $weekkeys[0]);
            $nextwnum = $weekkeys[array_search($wnum, $weekkeys, true) + 1] ?? null;
            $nextunit = $nextwnum !== null ? $weeksbynum[$nextwnum]['unit'] : null;
            $isunitend = ($wnum === $lastweekkey) || ($wk['unit'] !== '' && $nextunit !== $wk['unit']);

            $prevunit = $wk['unit'];
            $items[] = [
                'title' => $title,
                'unit' => self::trim_dangling_spanish_stopword($wk['unit']),
                'strategy' => $strategy,
                'topics' => $orderedtopics,
                'product' => $isunitend ? $unitproduct : '',
                'resources' => $unitres,
                'bibliography' => $unitbib,
                'is_unit_start' => $isunitstart,
                'is_unit_end' => $isunitend,
            ];
        }

        return $items;
    }

    /**
     * Converts parsed didactic units into section items when individual week rows are absent.
     *
     * @param array $units Parsed unit records.
     * @return array<int, array>
     */
    protected static function units_to_section_items(array $units): array {
        $items = [];
        foreach (array_values($units) as $idx => $u) {
            $lines = array_values(array_filter($u['lines'], static function ($l) {
                return core_text::strlen(trim($l)) > 3;
            }));
            $items[] = [
                'title' => $u['title'],
                'unit' => $u['title'],
                'strategy' => '',
                'topics' => array_slice($lines, 0, 16),
                'product' => $u['product'],
                'resources' => $u['resources'],
                'bibliography' => $u['bibliography'],
                'is_unit_start' => true,
                'is_unit_end' => true,
            ];
        }
        return $items;
    }

    /**
     * Builds fallback sections when a syllabus uses non-standard headings.
     *
     * @param string[] $lines Normalized lines.
     * @param string $preferredformat 'weeks' or 'units'.
     * @return array<int, array>
     */
    protected static function build_fallback_syllabus_items(array $lines, string $preferredformat): array {
        $nonempty = array_values(array_filter($lines, static function ($l) {
            return core_text::strlen($l) > 6;
        }));
        $count = ($preferredformat === template_manager::STRUCTURE_WEEKS) ? template_manager::DEFAULT_WEEKS : 4;
        $chunksize = max(1, (int) ceil(count($nonempty) / $count));
        $chunks = array_chunk($nonempty, $chunksize);
        $items = [];

        for ($i = 0; $i < $count; $i++) {
            $chunk = array_slice($chunks[$i] ?? [], 0, 10);
            $items[] = [
                'title' => !empty($chunk[0]) ? core_text::substr($chunk[0], 0, 90) : '',
                'unit' => '',
                'strategy' => '',
                'topics' => $chunk,
                'product' => ($i === $count - 1) ? get_string('defaultfinalproduct', 'local_coursedesignfree') : '',
                'resources' => '',
                'bibliography' => '',
                'is_unit_start' => ($i % 4 === 0),
                'is_unit_end' => (($i + 1) % 4 === 0 || $i === $count - 1),
            ];
        }
        return $items;
    }

    /**
     * Detects the assigned teacher name from enrolled course teachers, falling back to
     * syllabus metadata when no teacher is enrolled yet.
     *
     * @param stdClass $course Course record.
     * @param string $fulltext Full syllabus plain text.
     * @return string
     */
    protected static function detect_welcome_teacher_name(stdClass $course, string $fulltext = ''): string {
        global $USER;

        $teachers = template_manager::get_course_teachers($course);
        if (!empty($teachers)) {
            $names = [];
            foreach ($teachers as $teacher) {
                $name = trim((string) ($teacher->fullname ?? ''));
                if ($name !== '') {
                    $names[] = $name;
                }
            }
            if (!empty($names)) {
                return implode(', ', $names);
            }
        }

        if ($fulltext !== '') {
            $pat = '/(?:Docente(?:\(s\))?|Profesor(?:a)?|Catedr[aá]tico(?:\(a\))?)\s*[:\-]\s*([^\r\n]+)/iu';
            if (preg_match($pat, $fulltext, $m)) {
                $candidate = trim((string) preg_replace(
                    '/\s+(?:Correo|Email|Condici[oó]n|Categor[ií]a|Dedicaci[oó]n|\d+\.\d+\.).*$/iu',
                    '',
                    $m[1]
                ));
                if (core_text::strlen($candidate) >= 3) {
                    return core_text::substr($candidate, 0, 140);
                }
            }
        }

        if (isloggedin() && !isguestuser() && !empty($USER->id) && !is_siteadmin()) {
            return fullname($USER);
        }

        return '';
    }

    /**
     * Reflows soft PDF line wraps into clean, justified HTML paragraphs.
     *
     * @param string $text Raw extracted text.
     * @return string
     */
    protected static function format_justified_paragraphs(string $text): string {
        $text = str_replace(["\r\n", "\r"], "\n", trim($text));
        if ($text === '') {
            return '';
        }

        $blocks = preg_split("/\n\s*\n+/", $text) ?: [$text];
        $paragraphs = [];
        foreach ($blocks as $block) {
            $lines = array_values(array_filter(array_map('trim', explode("\n", $block)), static function ($l) {
                return $l !== '';
            }));
            if (empty($lines)) {
                continue;
            }
            $joined = '';
            foreach ($lines as $line) {
                if ($joined === '') {
                    $joined = $line;
                } else if (substr($joined, -1) === '-' && preg_match('/^[a-záéíóúñ]/u', $line)) {
                    $joined = substr($joined, 0, -1) . $line;
                } else {
                    $joined .= ' ' . $line;
                }
            }
            $joined = trim((string) preg_replace('/\s{2,}/', ' ', $joined));
            $joined = (string) preg_replace('/\bmuestr\s+eo\b/iu', 'muestreo', $joined);
            $splitpat = '/(?<=\.)\s+(?=(?:El curso comprende|Tiene como prop[oó]sito|La asignatura|El estudiante)\b)/u';
            $subparas = preg_split($splitpat, $joined) ?: [$joined];
            foreach ($subparas as $sp) {
                $sp = trim($sp);
                if ($sp === '') {
                    continue;
                }
                $paragraphs[] = '<p class="local-cdf-welcome-p" '
                    . 'style="text-align: justify; margin: 0 0 0.75rem 0; line-height: 1.65;">'
                    . s($sp)
                    . '</p>';
            }
        }

        return implode('', $paragraphs);
    }

    /**
     * Infers a clean academic discipline/context phrase for instructions from the Sumilla and course title.
     *
     * @param string $coursename Course full name.
     * @param string $sumilla Extracted Sumilla text.
     * @return string
     */
    protected static function extract_course_domain_phrase(string $coursename, string $sumilla): string {
        $haystack = core_text::strtolower($coursename . ' ' . $sumilla);
        if (strpos($haystack, 'investigaciones jur') !== false || strpos($haystack, 'derecho') !== false) {
            return get_string('aidomain_legal', 'local_coursedesignfree');
        }
        if (preg_match('/carrera\s+profesional\s+de\s+([^\.,;\r\n]+)/iu', $sumilla, $m)) {
            $career = trim($m[1]);
            if ($career !== '') {
                return get_string('aidomain_career', 'local_coursedesignfree', $career);
            }
        }
        return get_string('aidomain_course', 'local_coursedesignfree', $coursename);
    }

    /**
     * Extracts General Data, Sumilla, Methodology, Evaluation, and Bibliography from syllabus text.
     *
     * @param string[] $lines Normalized lines.
     * @param string $fulltext Full syllabus plain text.
     * @param string $coursename Course full name.
     * @param string $teachername Optional detected teacher name for the welcome footer.
     * @return array{welcome_html: string, general_page_html: string, bibliography: string, domain_phrase: string}
     */
    protected static function extract_syllabus_metadata(
        array $lines,
        string $fulltext,
        string $coursename,
        string $teachername = ''
    ): array {
        $sumilla = '';
        $competencias = '';
        $metodologia = '';
        $evaluacion = '';
        $bibliografia = '';

        $sectiontext = static function (string $startpat, string $endpat) use ($fulltext): string {
            $pat = '/' . $startpat . '\s*[:.]?\s*(.{20,3500}?)(?=' . $endpat . '|$)/isu';
            if (preg_match($pat, $fulltext, $m)) {
                return trim((string) preg_replace('/[ \t]{2,}/', ' ', $m[1]));
            }
            return '';
        };

        $sumilla = $sectiontext('II\.\s*SUMILLA', '\s*(?:\r?\n|\s)\s*(?:III+\s*\.|3\s*\.|COMPETENCIAS)\b');
        $sumilla = (string) preg_replace(
            '/(?:\s*(?:III|IV|V)+\s*\.\s*(?:COMPETENCIAS|PLANEACI[OÓ]N).*|\s+(?:III|IV)\.?|\s+3\.1\.\s*Competencias.*)$/isu',
            '',
            $sumilla
        );
        $sumilla = trim($sumilla);

        $competencias = $sectiontext('III\.\s*COMPETENCIAS', '\s+(?:IV\.|PLANEACI[OÓ]N)\b');
        $metodologia = $sectiontext('V\.\s*METODOLOG[IÍ]A(?:\s+DE\s+LA\s+FORMACI[OÓ]N)?', '\s+VI\.\s');
        $evalendpat = '\s+(?:VIII\.|COMPETENCIAS\s+DOCENTES|XI\.)\b';
        $evaluacion = $sectiontext('VI+\s*\.\s*(?:MATRIZ\s+DE\s+VALORACI[OÓ]N|EVALUACI[OÓ]N)', $evalendpat);
        $bibliografia = $sectiontext('XI\.\s*BIBLIOGRAF[IÍ]A', '\s+(?:XII\.|ANEXOS)\b');

        $domainphrase = self::extract_course_domain_phrase($coursename, $sumilla);

        $welcome = self::extract_sumilla_html_from_text($fulltext);
        if ($welcome === '') {
            $welcome = '<p class="local-cdf-welcome-p" style="text-align: justify; line-height: 1.65;">'
                . get_string('defaultwelcomebody', 'local_coursedesignfree')
                . '</p>';
        }
        $welcome .= self::build_welcome_teacher_footer_from_names(
            $teachername !== '' ? array_map('trim', explode(',', $teachername)) : []
        );

        $generalhtml = '<h3>' . s($coursename) . '</h3>';
        if ($competencias !== '') {
            $generalhtml .= '<h4>' . get_string('aicomp_competencies', 'local_coursedesignfree') . '</h4>'
                . '<p style="text-align: justify;">' . nl2br(s($competencias)) . '</p>';
        }
        if ($metodologia !== '') {
            $generalhtml .= '<h4>' . get_string('aicomp_methodology', 'local_coursedesignfree') . '</h4>'
                . '<p style="text-align: justify;">' . nl2br(s($metodologia)) . '</p>';
        }
        if ($evaluacion !== '') {
            $generalhtml .= '<h4>' . get_string('aicomp_evaluation', 'local_coursedesignfree') . '</h4>'
                . '<p style="text-align: justify;">' . nl2br(s($evaluacion)) . '</p>';
        }
        if ($bibliografia !== '') {
            $generalhtml .= '<h4>' . get_string('aicomp_bibliography', 'local_coursedesignfree') . '</h4>'
                . '<p style="text-align: justify;">' . nl2br(s($bibliografia)) . '</p>';
        }
        if ($generalhtml === '<h3>' . s($coursename) . '</h3>') {
            $generalhtml .= '<p>' . get_string('defaultsyllabusintro', 'local_coursedesignfree') . '</p>';
        }

        return [
            'welcome_html' => $welcome,
            'general_page_html' => $generalhtml,
            'bibliography' => $bibliografia,
            'domain_phrase' => $domainphrase,
        ];
    }

    /**
     * Builds structured section summary HTML.
     *
     * @param string $unit Unit header.
     * @param string $strategy Teaching strategy.
     * @param string[] $topics Topics extracted from syllabus.
     * @param string $product Unit product/evidence if ending week.
     * @return string
     */
    protected static function build_section_summary_html(
        string $unit,
        string $strategy,
        array $topics,
        string $product
    ): string {
        $html = '';
        if ($unit !== '') {
            $html .= '<p><strong>' . s($unit) . '</strong></p>';
        }
        if ($strategy !== '') {
            $html .= '<p><em>' . get_string('aisummary_strategy', 'local_coursedesignfree') . '</em> '
                . s($strategy) . '</p>';
        }
        $clean = array_values(array_filter(array_map('trim', $topics), static function ($l) {
            return core_text::strlen($l) > 4;
        }));
        if (!empty($clean)) {
            $html .= '<ul>';
            foreach (array_slice($clean, 0, 8) as $t) {
                $html .= '<li>' . s(self::safe_truncate_words($t, 360)) . '</li>';
            }
            $html .= '</ul>';
        }
        if ($product !== '') {
            $html .= '<p><strong>' . get_string('aisummary_product', 'local_coursedesignfree') . '</strong> '
                . s($product) . '</p>';
        }
        return $html;
    }

    /**
     * Builds full Study Guide HTML for a mod_page resource.
     *
     * @param string $secname Section title.
     * @param string $unit Parent unit title.
     * @param string $strategy Strategy text.
     * @param string[] $topics Syllabus topics.
     * @param string $product Expected product/evidence.
     * @param string $biblio Bibliography excerpt.
     * @return string
     */
    protected static function build_study_guide_html(
        string $secname,
        string $unit,
        string $strategy,
        array $topics,
        string $product,
        string $biblio
    ): string {
        $html = '<h3>' . s($secname) . '</h3>';
        if ($unit !== '') {
            $html .= '<p><strong>' . get_string('aiguide_unit', 'local_coursedesignfree') . '</strong> ' . s($unit) . '</p>';
        }
        if ($strategy !== '') {
            $html .= '<p><strong>' . get_string('aiguide_strategy', 'local_coursedesignfree') . '</strong> '
                . s($strategy) . '</p>';
        }
        $html .= '<h4>' . get_string('aiguide_topics', 'local_coursedesignfree') . '</h4><ul>';
        foreach (array_slice($topics, 0, 12) as $t) {
            if (core_text::strlen(trim($t)) > 3) {
                $html .= '<li>' . s($t) . '</li>';
            }
        }
        $html .= '</ul>';
        if ($product !== '') {
            $html .= '<h4>' . get_string('aiguide_product', 'local_coursedesignfree') . '</h4><p>'
                . s($product) . '</p>';
        }
        if ($biblio !== '') {
            $html .= '<h4>' . get_string('aiguide_references', 'local_coursedesignfree') . '</h4><p>'
                . nl2br(s(core_text::substr($biblio, 0, 700))) . '</p>';
        }
        return $html;
    }

    /**
     * Builds the right-aligned welcome footer showing singular "Docente:" or plural "Docentes:".
     *
     * @param string[] $names Non-empty teacher names.
     * @return string
     */
    public static function build_welcome_teacher_footer_from_names(array $names): string {
        $clean = [];
        foreach ($names as $n) {
            $n = trim((string) $n);
            if ($n !== '' && !in_array($n, $clean, true)) {
                $clean[] = $n;
            }
        }
        if (empty($clean)) {
            return '';
        }
        $key = (count($clean) > 1) ? 'welcometeachersfooter' : 'welcometeacherfooter';
        return '<div class="local-cdf-welcome-footer" '
            . 'style="margin-top: 1rem; padding-top: 0.65rem; border-top: 1px solid rgba(0, 0, 0, 0.14); '
            . 'text-align: right; font-weight: 600;">'
            . s(get_string($key, 'local_coursedesignfree', implode(', ', $clean)))
            . '</div>';
    }

    /**
     * Strips trailing incomplete Spanish articles, prepositions, pronouns, or conjunctions.
     *
     * @param string $text Candidate phrase.
     * @return string
     */
    protected static function trim_dangling_spanish_stopword(string $text): string {
        $text = trim($text, " \t\n\r\0\x0B.,;:-");
        $stoppat = '/\s+(?:de|del|la|el|los|las|un|una|unos|unas|y|e|o|u|en|a|al|para|por|con|sin|'
            . 'su|sus|que|sobre|entre|se|le|les|me|te|nos)$/iu';
        for ($i = 0; $i < 4; $i++) {
            $next = trim((string) preg_replace($stoppat, '', $text), " \t\n\r\0\x0B.,;:-");
            if ($next === $text || core_text::strlen($next) < 6) {
                break;
            }
            $text = $next;
        }
        return $text;
    }

    /**
     * Truncates text strictly at a complete word boundary and trims trailing dangling stopwords.
     *
     * @param string $text Input text.
     * @param int $maxlen Maximum length.
     * @return string
     */
    protected static function safe_truncate_words(string $text, int $maxlen): string {
        $text = trim((string) preg_replace('/\s{2,}/', ' ', $text));
        if (core_text::strlen($text) <= $maxlen) {
            return self::trim_dangling_spanish_stopword($text);
        }
        $cut = core_text::substr($text, 0, $maxlen);
        $nextchar = core_text::substr($text, $maxlen, 1);
        if ($nextchar !== '' && !preg_match('/^[\s.,;:!?)]/u', $nextchar)) {
            $lastspace = core_text::strrpos($cut, ' ');
            if ($lastspace !== false && $lastspace >= (int) ($maxlen * 0.45)) {
                $cut = core_text::substr($cut, 0, $lastspace);
            }
        }
        return self::trim_dangling_spanish_stopword($cut);
    }

    /**
     * Formats prepositions cleanly in Spanish (e.g. "a" + "el ámbito" -> "al ámbito").
     *
     * @param string $prep Preposition ('a' or 'en').
     * @param string $phrase Target noun phrase.
     * @return string
     */
    protected static function format_spanish_domain_clause(string $prep, string $phrase): string {
        $phrase = trim($phrase);
        $key = ($prep === 'a') ? 'aidomain_to' : 'aidomain_in';
        $clause = get_string($key, 'local_coursedesignfree', $phrase);
        if (stripos($clause, 'a el ') === 0) {
            return 'al ' . substr($clause, 5);
        }
        return $clause;
    }

    /**
     * Derives a concise, complete topic title (without week/unit prefixes or redundant type labels).
     *
     * @param string $secname Section title.
     * @param string[] $cleanbullets Cleaned syllabus topic lines.
     * @return string
     */
    protected static function build_concise_activity_topic(string $secname, array $cleanbullets): string {
        $stripper = static function (string $text): string {
            $s = self::fix_pdf_word_splits(trim($text));
            $s = (string) preg_replace('/^(?:Semana|Week|Unidad|Unit|Sesi[oó]n)\s*\d+\s*[:.\-\s]*/iu', '', $s);
            $s = (string) preg_replace('/^\d+\s*[°º]\s*(?:\(\s*\d+\s*\))?\s*[:.\-\s]*/iu', '', $s);
            $s = (string) preg_replace(
                '/^(?:Taller\s+pr[aá]ctico|Taller\s+integrador|Pr[aá]ctica|Evaluaci[oó]n)\s*(?:de|sobre)?\s*/iu',
                '',
                $s
            );
            $s = (string) preg_replace('/\b\d+\s*(?:HT|HP|H\.?)\b/iu', '', $s);
            return self::trim_dangling_spanish_stopword($s);
        };

        $candidates = [];
        foreach ($cleanbullets as $b) {
            $cleanb = $stripper($b);
            if ($cleanb === '' || core_text::strlen($cleanb) < 10) {
                continue;
            }
            $skippat = '/^(?:Presentaci[oó]n\s+del\s+S[IÍ]LABO|Exposici[oó]n\s+dialogada|'
                . 'A\s+partir\s+de|Los\s+estudiantes|PRODUCTOS|BIBLIOGRAF|RECURSOS)/iu';
            if (preg_match($skippat, $cleanb)) {
                continue;
            }
            $candidates[] = $cleanb;
        }
        $candidates[] = $stripper($secname);

        foreach ($candidates as $cand) {
            if ($cand !== '' && !preg_match('/^Presentaci[oó]n\s+del\s+S[IÍ]LABO/iu', $cand)) {
                $parts = preg_split('/\s*[.;:]\s+/', $cand);
                $first = trim((string) ($parts[0] ?? ''));
                $chosen = ($first !== '' && core_text::strlen($first) >= 14) ? $first : $cand;
                if (core_text::strlen($chosen) > 90) {
                    $subparts = preg_split('/\s*,\s+/', $chosen);
                    if (!empty($subparts[0]) && core_text::strlen($subparts[0]) >= 20 && core_text::strlen($subparts[0]) <= 90) {
                        $chosen = trim($subparts[0]);
                    } else {
                        $chosen = self::safe_truncate_words($chosen, 90);
                    }
                } else {
                    $chosen = self::trim_dangling_spanish_stopword($chosen);
                }
                return core_text::strtoupper(core_text::substr($chosen, 0, 1)) . core_text::substr($chosen, 1);
            }
        }

        $fallback = self::safe_truncate_words($stripper($secname), 90);
        return $fallback !== '' ? $fallback : self::safe_truncate_words($secname, 90);
    }

    /**
     * Joins up to 2 concrete, complete syllabus concepts without mid-word truncation.
     *
     * @param string[] $cleanbullets Cleaned syllabus lines.
     * @param string $fallback Fallback topic phrase.
     * @return string
     */
    protected static function build_concepts_clause(array $cleanbullets, string $fallback): string {
        $items = [];
        foreach ($cleanbullets as $b) {
            $t = self::fix_pdf_word_splits(trim((string) preg_replace('/\b\d+\s*(?:HT|HP|H\.?)\b/iu', '', $b)));
            $t = trim((string) preg_replace('/^(?:Semana|Unidad)\s*\d+\s*[:.\-\s]*/iu', '', $t));
            if (core_text::strlen($t) < 8) {
                continue;
            }
            if (preg_match('/^(?:Presentaci[oó]n\s+del\s+S[IÍ]LABO|PRODUCTOS|BIBLIOGRAF|RECURSOS)/iu', $t)) {
                continue;
            }
            $t = self::safe_truncate_words($t, 280);
            if ($t !== '') {
                $items[] = $t;
            }
            if (count($items) >= 2) {
                break;
            }
        }

        if (empty($items)) {
            return $fallback;
        }
        if (count($items) === 1) {
            return $items[0];
        }
        return $items[0] . ' y ' . $items[1];
    }

    /**
     * Builds complete activities & resources plan (PPTX, Study Guide, Forum, Assignment) per section.
     *
     * @param string $coursename Course full name.
     * @param int $secnum Section number.
     * @param string $sectionlabel Localized short section label (e.g. "Semana 5").
     * @param int $totalitems Total sections count.
     * @param string $secname Section title.
     * @param string $unit Parent unit title.
     * @param string $strategy Teaching strategy.
     * @param string[] $topics Topics for this section.
     * @param string $product Unit deliverable/product.
     * @param string $resourcesnote Syllabus resources line.
     * @param string $biblio Bibliography excerpt.
     * @param array $metadata Course-wide metadata.
     * @param bool $isunitstart Whether section starts a unit.
     * @param bool $isunitend Whether section ends a unit.
     * @return array
     */
    protected static function build_section_activities_plan(
        string $coursename,
        int $secnum,
        string $sectionlabel,
        int $totalitems,
        string $secname,
        string $unit,
        string $strategy,
        array $topics,
        string $product,
        string $resourcesnote,
        string $biblio,
        array $metadata,
        bool $isunitstart,
        bool $isunitend
    ): array {
        $activities = [];
        $domainphrase = (string) ($metadata['domain_phrase'] ?? ('el contexto de ' . $coursename));

        // 1. Downloadable PowerPoint presentation (.pptx) with structured slides.
        $cleanbullets = array_values(array_filter(array_map('trim', $topics), static function ($l) {
            return core_text::strlen($l) > 4;
        }));
        if (empty($cleanbullets)) {
            $cleanbullets = [$secname];
        }
        $concisetopic = self::build_concise_activity_topic($secname, $cleanbullets);
        $conceptsclause = self::build_concepts_clause($cleanbullets, $concisetopic);

        $slides = [
            [
                'type' => 'cover',
                'subtitle' => $unit !== '' ? $unit : $coursename,
                'title' => $secname,
                'footer' => $coursename,
            ],
            [
                'type' => 'content',
                'title' => get_string('pptxslidepurpose', 'local_coursedesignfree'),
                'subtitle' => $unit !== '' ? $unit : $secname,
                'bullets' => array_merge(
                    $strategy !== '' ? [get_string('aipptx_strategy', 'local_coursedesignfree', $strategy)] : [],
                    array_slice($cleanbullets, 0, 4)
                ),
                'footer' => $secname,
            ],
            [
                'type' => 'content',
                'title' => get_string('pptxslidecontents', 'local_coursedesignfree'),
                'subtitle' => $secname,
                'bullets' => array_slice($cleanbullets, 0, 7),
                'footer' => $coursename,
            ],
            [
                'type' => 'content',
                'title' => get_string('pptxslideactivity', 'local_coursedesignfree'),
                'subtitle' => $product !== '' ? $product : get_string('defaultactivitysubtitle', 'local_coursedesignfree'),
                'bullets' => array_filter([
                    $product !== ''
                        ? get_string('aipptx_evidence', 'local_coursedesignfree', $product)
                        : get_string('aipptx_defaultactivity', 'local_coursedesignfree'),
                    $resourcesnote !== '' ? $resourcesnote : '',
                    $biblio !== ''
                        ? get_string('aipptx_biblio', 'local_coursedesignfree', core_text::substr($biblio, 0, 180))
                        : '',
                ]),
                'footer' => $coursename,
            ],
        ];
        $pptfilename = get_string('aipptx_filenameprefix', 'local_coursedesignfree')
            . str_pad((string) $secnum, 2, '0', STR_PAD_LEFT) . '.pptx';
        $activities[] = [
            'type' => 'pptx',
            'name' => get_string('pptxresourcetitle', 'local_coursedesignfree', $secname),
            'intro' => '<p>' . s(get_string('pptxresourceintro', 'local_coursedesignfree', $secname)) . '</p>',
            'filename' => $pptfilename,
            'coursename' => $coursename,
            'sectiontitle' => $secname,
            'slides' => $slides,
        ];

        // 2. Detailed Study Guide (mod_page).
        $activities[] = [
            'type' => 'page',
            'name' => get_string('aifallbackpagetitle', 'local_coursedesignfree', $secname),
            'intro' => '<p>' . s($secname) . '</p>',
            'content' => self::build_study_guide_html($secname, $unit, $strategy, $cleanbullets, $product, $biblio),
        ];

        // 3. Topic-specific Forum activity with complete sentences and structured participation instructions.
        $joined = core_text::strtolower($strategy . ' ' . $resourcesnote . ' ' . implode(' ', $cleanbullets));
        $wantsforum = $isunitstart
            || $isunitend
            || strpos($joined, 'foro') !== false
            || strpos($joined, 'debate') !== false
            || strpos($joined, 'dialogada') !== false
            || strpos($joined, 'responsabilidad social') !== false;
        if ($wantsforum) {
            $iscaseforum = (strpos($joined, 'caso') !== false
                || strpos($joined, 'muestr') !== false
                || strpos($joined, 'análisis') !== false
                || strpos($joined, 'analisis') !== false
                || strpos($joined, 'hipótesis') !== false
                || strpos($joined, 'hipotesis') !== false);
            $forumtitle = $iscaseforum
                ? get_string('aiforum_casetitle', 'local_coursedesignfree', $concisetopic)
                : get_string('aiforum_debatetitle', 'local_coursedesignfree', $concisetopic);

            $unitclause = $unit !== ''
                ? get_string('aiforum_unitclause', 'local_coursedesignfree', self::trim_dangling_spanish_stopword($unit))
                : '';
            $forumlead = get_string('aiforum_introlead', 'local_coursedesignfree', (object) [
                'section' => s($sectionlabel),
                'topic' => s($concisetopic),
                'concepts' => s($conceptsclause),
                'domainin' => s(self::format_spanish_domain_clause('en', $domainphrase)),
            ]);
            $forumintro = '<p style="text-align: justify;">' . $forumlead . '</p>'
                . '<p class="mb-1"><strong>' . get_string('aiforum_instrheading', 'local_coursedesignfree') . '</strong></p>'
                . '<ul>'
                . '<li>' . get_string('aiforum_instr1', 'local_coursedesignfree', s($sectionlabel)) . '</li>'
                . '<li>' . get_string('aiforum_instr2', 'local_coursedesignfree', (object) [
                    'concepts' => s($conceptsclause),
                    'unitclause' => s($unitclause),
                ]) . '</li>'
                . '<li>' . get_string('aiforum_instr3', 'local_coursedesignfree') . '</li>'
                . '</ul>';

            $activities[] = [
                'type' => 'forum',
                'name' => self::safe_truncate_words($forumtitle, 240),
                'intro' => $forumintro,
                'content' => '',
            ];
        }

        // 4. Strictly classified Assignment (Evaluation, Practical workshop, or Applied practice).
        $wantstask = $isunitend
            || $product !== ''
            || strpos($joined, 'taller') !== false
            || strpos($joined, 'ejercicio') !== false
            || strpos($joined, 'caso') !== false
            || strpos($joined, 'práctica') !== false
            || strpos($joined, 'practica') !== false
            || strpos($joined, 'examen') !== false
            || strpos($joined, 'evaluaci') !== false
            || strpos($joined, 'informe') !== false
            || strpos($joined, 'investigaci') !== false;
        if ($wantstask) {
            $cleanprod = trim((string) preg_replace('/^\(?EVIDENCIAS?\)?\s*[:\-]?\s*/iu', '', trim($product)));
            $cleanprod = self::safe_truncate_words($cleanprod, 120);
            $iseval = (strpos($joined, 'examen') !== false
                || strpos($joined, 'evaluaci') !== false
                || strpos($joined, 'prueba') !== false);
            $istaller = (!$iseval && strpos($joined, 'taller') !== false);
            $domainto = self::format_spanish_domain_clause('a', $domainphrase);
            $domainin = self::format_spanish_domain_clause('en', $domainphrase);

            if ($iseval) {
                $tasktitle = get_string('aiassign_evaltitle', 'local_coursedesignfree', $concisetopic);
                $tasklead = get_string('aiassign_evallead', 'local_coursedesignfree', (object) [
                    'section' => s($sectionlabel),
                    'concepts' => s($conceptsclause),
                    'domainto' => s($domainto),
                ]);
            } else if ($istaller) {
                $tasktitle = get_string('aiassign_worktitle', 'local_coursedesignfree', $concisetopic);
                $taskgoal = ($isunitend && $cleanprod !== '')
                    ? get_string('aiassign_workgoal_prod', 'local_coursedesignfree', $cleanprod)
                    : get_string('aiassign_workgoal_default', 'local_coursedesignfree');
                $tasklead = get_string('aiassign_worklead', 'local_coursedesignfree', (object) [
                    'section' => s($sectionlabel),
                    'concepts' => s($conceptsclause),
                    'goal' => s($taskgoal),
                    'domainin' => s($domainin),
                ]);
            } else {
                $tasktitle = get_string('aiassign_practtitle', 'local_coursedesignfree', $concisetopic);
                $taskgoal = ($isunitend && $cleanprod !== '')
                    ? get_string('aiassign_practgoal_prod', 'local_coursedesignfree', $cleanprod)
                    : get_string('aiassign_practgoal_default', 'local_coursedesignfree');
                $tasklead = get_string('aiassign_practlead', 'local_coursedesignfree', (object) [
                    'section' => s($sectionlabel),
                    'concepts' => s($conceptsclause),
                    'goal' => s($taskgoal),
                    'domainin' => s($domainin),
                ]);
            }

            $taskintro = '<p style="text-align: justify;">' . $tasklead . '</p>';
            $bullets = [];
            if ($strategy !== '') {
                $cleanstrat = self::trim_dangling_spanish_stopword($strategy);
                if ($cleanstrat !== '') {
                    $bullets[] = get_string('aiassign_bullet_strategy', 'local_coursedesignfree', s($cleanstrat));
                }
            }
            if (empty($bullets)) {
                $bullets[] = get_string('aiassign_bullet_default', 'local_coursedesignfree', s($sectionlabel));
            }
            if ($cleanprod !== '') {
                $bullets[] = get_string('aiassign_bullet_prod', 'local_coursedesignfree', s($cleanprod));
            } else {
                $bullets[] = get_string('aiassign_bullet_attach', 'local_coursedesignfree');
            }
            $taskintro .= '<p class="mb-1"><strong>' . get_string('aiassign_bulletshead', 'local_coursedesignfree')
                . '</strong></p><ul>';
            foreach ($bullets as $b) {
                $taskintro .= '<li>' . $b . '</li>';
            }
            $taskintro .= '</ul>';

            $activities[] = [
                'type' => 'assign',
                'name' => self::safe_truncate_words($tasktitle, 240),
                'intro' => $taskintro,
                'content' => '',
            ];
        }

        return $activities;
    }

    /**
     * Creates a core Moodle module (page, forum, assign, label, or pptx resource) inside a section.
     *
     * @param stdClass $course Course record.
     * @param int $sectionnum Section number.
     * @param array $act Normalized activity definition.
     * @param array $modules Map of module name -> module ID.
     * @return int|null Created course module ID, or null if unavailable.
     */
    public static function create_section_activity(stdClass $course, int $sectionnum, array $act, array $modules): ?int {
        global $DB;

        $type = $act['type'];
        if ($type === 'pptx') {
            return self::create_pptx_resource_activity($course, $sectionnum, $act, $modules);
        }

        if (empty($modules[$type])) {
            return null;
        }

        $moduleinfo = new stdClass();
        $moduleinfo->modulename = $type;
        $moduleinfo->module = (int) $modules[$type];
        $moduleinfo->course = $course->id;
        $moduleinfo->section = $sectionnum;
        $moduleinfo->visible = 1;
        $moduleinfo->visibleoncoursepage = 1;
        $moduleinfo->name = core_text::substr((string) $act['name'], 0, 245);
        $moduleinfo->introeditor = [
            'text' => !empty($act['intro']) ? $act['intro'] : '<p>' . s($act['name']) . '</p>',
            'format' => FORMAT_HTML,
            'itemid' => 0,
        ];
        $moduleinfo->showdescription = ($type === 'label' || $type === 'forum') ? 1 : 0;
        $moduleinfo->cmidnumber = '';
        $moduleinfo->groupmode = 0;
        $moduleinfo->groupingid = 0;
        $moduleinfo->completion = 0;

        if ($type === 'page') {
            $pagehtml = !empty($act['content']) ? $act['content'] : $moduleinfo->introeditor['text'];
            $moduleinfo->content = $pagehtml;
            $moduleinfo->contentformat = FORMAT_HTML;
            $moduleinfo->page = [
                'text' => $pagehtml,
                'format' => FORMAT_HTML,
                'itemid' => 0,
            ];
            $moduleinfo->display = defined('RESOURCELIB_DISPLAY_OPEN') ? RESOURCELIB_DISPLAY_OPEN : 5;
            $moduleinfo->printintro = 1;
            $moduleinfo->printlastmodified = 1;
        } else if ($type === 'forum') {
            $moduleinfo->type = 'general';
            $moduleinfo->assessed = 0;
            $moduleinfo->assesstimestart = 0;
            $moduleinfo->assesstimefinish = 0;
            $moduleinfo->scale = 100;
            $moduleinfo->grade_forum = 0;
            $moduleinfo->grade_forum_notify = 0;
            $moduleinfo->duedate = 0;
            $moduleinfo->cutoffdate = 0;
            $moduleinfo->forcesubscribe = 0;
            $moduleinfo->trackingtype = 1;
            $moduleinfo->maxbytes = $course->maxbytes ?? 0;
            $moduleinfo->maxattachments = 9;
            $moduleinfo->blockperiod = 0;
            $moduleinfo->blockafter = 0;
            $moduleinfo->warnafter = 0;
            $moduleinfo->displaywordcount = 0;
            $moduleinfo->lockdiscussionafter = 0;
            $moduleinfo->rsstype = 0;
            $moduleinfo->rssarticles = 0;
        } else if ($type === 'assign') {
            $moduleinfo->alwaysshowdescription = 1;
            $moduleinfo->submissiondrafts = 0;
            $moduleinfo->requiresubmissionstatement = 0;
            $moduleinfo->sendnotifications = 0;
            $moduleinfo->sendlatenotifications = 0;
            $moduleinfo->sendstudentnotifications = 1;
            $moduleinfo->duedate = 0;
            $moduleinfo->allowsubmissionsfromdate = 0;
            $moduleinfo->cutoffdate = 0;
            $moduleinfo->gradingduedate = 0;
            $moduleinfo->timelimit = 0;
            $moduleinfo->grade = 20;
            $moduleinfo->completionsubmit = 0;
            $moduleinfo->teamsubmission = 0;
            $moduleinfo->requireallteammemberssubmit = 0;
            $moduleinfo->teamsubmissiongroupingid = 0;
            $moduleinfo->blindmarking = 0;
            $moduleinfo->hidegrader = 0;
            $moduleinfo->preventsubmissionnotingroup = 0;
            $moduleinfo->attemptreopenmethod = 'untilpass';
            $moduleinfo->maxattempts = -1;
            $moduleinfo->markingworkflow = 0;
            $moduleinfo->markingallocation = 0;
            $moduleinfo->markinganonymous = 0;
            $moduleinfo->submissionattachments = 0;
            $moduleinfo->gradepenalty = 0;
            $moduleinfo->assignsubmission_onlinetext_enabled = 1;
            $moduleinfo->assignsubmission_file_enabled = 1;
            $moduleinfo->assignsubmission_file_maxfiles = 2;
            $moduleinfo->assignsubmission_file_maxsizebytes = $course->maxbytes ?? 0;
            $moduleinfo->assignsubmission_file_filetypes = '';
            $moduleinfo->assignfeedback_comments_enabled = 1;
        }

        $wasintx = $DB->is_transaction_started();
        try {
            $created = add_moduleinfo($moduleinfo, $course);
            return (int) $created->coursemodule;
        } catch (\Throwable $e) {
            debugging('local_coursedesignfree: add_moduleinfo failed for ' . $type . ': ' . $e->getMessage(), DEBUG_DEVELOPER);
            if (!$wasintx && $DB->is_transaction_started()) {
                $DB->force_transaction_rollback();
            }
            if ($type !== 'page' && !empty($modules['page'])) {
                $act['type'] = 'page';
                $act['content'] = $act['intro'];
                return self::create_section_activity($course, $sectionnum, $act, $modules);
            }
            return null;
        }
    }

    /**
     * Generates a downloadable .pptx presentation file and stores it as a mod_resource.
     *
     * @param stdClass $course Course record.
     * @param int $sectionnum Section number.
     * @param array $act Activity specification with slides.
     * @param array $modules Map of module name -> ID.
     * @return int|null Created course module ID, or null if skipped.
     */
    protected static function create_pptx_resource_activity(
        stdClass $course,
        int $sectionnum,
        array $act,
        array $modules
    ): ?int {
        global $DB, $USER;

        if (empty($modules['resource']) || empty($USER->id)) {
            return null;
        }

        $tmppath = pptx_generator::create_pptx_temp_file(
            (string) ($act['coursename'] ?? $course->fullname),
            (string) ($act['sectiontitle'] ?? $act['name']),
            (array) ($act['slides'] ?? [])
        );
        if ($tmppath === null || !file_exists($tmppath) || filesize($tmppath) <= 0) {
            return null;
        }

        $wasintx = $DB->is_transaction_started();
        try {
            $draftitemid = file_get_unused_draft_itemid();
            $usercontext = context_user::instance($USER->id);
            $fs = get_file_storage();
            $filename = clean_filename((string) ($act['filename'] ?? 'Presentacion.pptx'));
            $fs->create_file_from_pathname([
                'contextid' => $usercontext->id,
                'component' => 'user',
                'filearea' => 'draft',
                'itemid' => $draftitemid,
                'filepath' => '/',
                'filename' => $filename !== '' ? $filename : 'Presentacion.pptx',
            ], $tmppath);

            $moduleinfo = new stdClass();
            $moduleinfo->modulename = 'resource';
            $moduleinfo->module = (int) $modules['resource'];
            $moduleinfo->course = $course->id;
            $moduleinfo->section = $sectionnum;
            $moduleinfo->visible = 1;
            $moduleinfo->visibleoncoursepage = 1;
            $moduleinfo->name = core_text::substr((string) $act['name'], 0, 245);
            $moduleinfo->introeditor = [
                'text' => (string) ($act['intro'] ?? ''),
                'format' => FORMAT_HTML,
                'itemid' => 0,
            ];
            $moduleinfo->showdescription = 1;
            $moduleinfo->files = $draftitemid;
            $moduleinfo->display = defined('RESOURCELIB_DISPLAY_AUTO') ? RESOURCELIB_DISPLAY_AUTO : 0;
            $moduleinfo->printintro = 1;
            $moduleinfo->showsize = 1;
            $moduleinfo->showtype = 1;
            $moduleinfo->showdate = 0;
            $moduleinfo->filterfiles = 0;
            $moduleinfo->popupwidth = 620;
            $moduleinfo->popupheight = 450;
            $moduleinfo->cmidnumber = '';
            $moduleinfo->groupmode = 0;
            $moduleinfo->groupingid = 0;
            $moduleinfo->completion = 0;

            $created = add_moduleinfo($moduleinfo, $course);
            return (int) $created->coursemodule;
        } catch (\Throwable $e) {
            debugging('local_coursedesignfree: pptx resource failed: ' . $e->getMessage(), DEBUG_DEVELOPER);
            if (!$wasintx && $DB->is_transaction_started()) {
                $DB->force_transaction_rollback();
            }
            return null;
        } finally {
            @unlink($tmppath);
        }
    }

    /**
     * Builds the mandatory teacher verification banner HTML displayed at the top of the course.
     *
     * @return string
     */
    public static function build_verification_notice_html(): string {
        $text = s(get_string('aiverificationnotice', 'local_coursedesignfree'));
        return '<div class="' . self::AI_NOTICE_MARKER . ' alert alert-warning p-3 mb-2" role="alert">'
            . '<strong>' . $text . '</strong>'
            . '</div>';
    }
}

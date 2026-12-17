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
 * Pure-PHP OOXML PowerPoint (.pptx) slide deck generator for course contents.
 *
 * @package    local_coursedesignfree
 * @copyright  2026 Carlos Zevallos
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_coursedesignfree;

use core_text;
use ZipArchive;

/**
 * Generates downloadable OOXML (.pptx) slide decks from structured syllabus sections.
 */
class pptx_generator {
    /** @var int Widescreen 16:9 slide width in EMUs (13.333 in). */
    public const SLIDE_WIDTH = 12192000;

    /** @var int Widescreen 16:9 slide height in EMUs (7.5 in). */
    public const SLIDE_HEIGHT = 6858000;

    /**
     * Generates a temporary .pptx file containing slides for a course week or unit.
     *
     * @param string $coursename Course full name.
     * @param string $sectiontitle Week or unit title.
     * @param array $slides Array of slide definitions ({type, title, subtitle, bullets, footer}).
     * @return string|null Path to generated temporary .pptx file, or null on failure.
     */
    public static function create_pptx_temp_file(string $coursename, string $sectiontitle, array $slides): ?string {
        if (!class_exists('ZipArchive') || empty($slides)) {
            return null;
        }

        $tmpdir = function_exists('make_request_directory') ? make_request_directory() : sys_get_temp_dir();
        $tmpbase = tempnam($tmpdir, 'cdf_ppt_');
        if ($tmpbase === false) {
            return null;
        }
        $tmppptx = $tmpbase . '.pptx';
        @unlink($tmpbase);

        $zip = new ZipArchive();
        if ($zip->open($tmppptx, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            return null;
        }

        $slidecount = count($slides);
        $zip->addFromString('[Content_Types].xml', self::build_content_types_xml($slidecount));
        $zip->addFromString('_rels/.rels', self::build_root_rels_xml());
        $zip->addFromString('docProps/core.xml', self::build_core_props_xml($sectiontitle, $coursename));
        $zip->addFromString('docProps/app.xml', self::build_app_props_xml($slidecount));
        $zip->addFromString('ppt/presentation.xml', self::build_presentation_xml($slidecount));
        $zip->addFromString('ppt/_rels/presentation.xml.rels', self::build_presentation_rels_xml($slidecount));
        $zip->addFromString('ppt/theme/theme1.xml', self::build_theme_xml());
        $zip->addFromString('ppt/slideMasters/slideMaster1.xml', self::build_slide_master_xml());
        $zip->addFromString('ppt/slideMasters/_rels/slideMaster1.xml.rels', self::build_slide_master_rels_xml());
        $zip->addFromString('ppt/slideLayouts/slideLayout1.xml', self::build_slide_layout_xml());
        $zip->addFromString('ppt/slideLayouts/_rels/slideLayout1.xml.rels', self::build_slide_layout_rels_xml());

        foreach (array_values($slides) as $idx => $slide) {
            $num = $idx + 1;
            $zip->addFromString("ppt/slides/slide{$num}.xml", self::build_slide_xml($slide, $num, $slidecount));
            $zip->addFromString("ppt/slides/_rels/slide{$num}.xml.rels", self::build_slide_rels_xml());
        }

        $zip->close();
        return file_exists($tmppptx) ? $tmppptx : null;
    }

    /**
     * Escapes text safely for OOXML XML attributes and text nodes.
     *
     * @param string $text Raw text.
     * @return string
     */
    protected static function xml_escape(string $text): string {
        $clean = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', ' ', $text);
        return htmlspecialchars(trim($clean), ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    /**
     * Builds [Content_Types].xml listing all slide parts.
     *
     * @param int $slidecount Number of slides.
     * @return string
     */
    protected static function build_content_types_xml(int $slidecount): string {
        $slidesxml = '';
        for ($i = 1; $i <= $slidecount; $i++) {
            $slidesxml .= '<Override PartName="/ppt/slides/slide' . $i . '.xml" '
                . 'ContentType="application/vnd.openxmlformats-officedocument.presentationml.slide+xml"/>';
        }

        return '<' . '?xml version="1.0" encoding="UTF-8" standalone="yes"?' . '>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/docProps/core.xml" '
            . 'ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>'
            . '<Override PartName="/docProps/app.xml" '
            . 'ContentType="application/vnd.openxmlformats-officedocument.extended-properties+xml"/>'
            . '<Override PartName="/ppt/presentation.xml" '
            . 'ContentType="application/vnd.openxmlformats-officedocument.presentationml.presentation.main+xml"/>'
            . '<Override PartName="/ppt/slideMasters/slideMaster1.xml" '
            . 'ContentType="application/vnd.openxmlformats-officedocument.presentationml.slideMaster+xml"/>'
            . '<Override PartName="/ppt/slideLayouts/slideLayout1.xml" '
            . 'ContentType="application/vnd.openxmlformats-officedocument.presentationml.slideLayout+xml"/>'
            . '<Override PartName="/ppt/theme/theme1.xml" '
            . 'ContentType="application/vnd.openxmlformats-officedocument.theme+xml"/>'
            . $slidesxml
            . '</Types>';
    }

    /**
     * Builds root _rels/.rels XML.
     *
     * @return string
     */
    protected static function build_root_rels_xml(): string {
        $base = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $pkg = 'http://schemas.openxmlformats.org/package/2006/relationships';
        return '<' . '?xml version="1.0" encoding="UTF-8" standalone="yes"?' . '>'
            . '<Relationships xmlns="' . $pkg . '">'
            . '<Relationship Id="rId1" Type="' . $base . '/officeDocument" Target="ppt/presentation.xml"/>'
            . '<Relationship Id="rId2" Type="' . $pkg . '/metadata/core-properties" Target="docProps/core.xml"/>'
            . '<Relationship Id="rId3" Type="' . $base . '/extended-properties" Target="docProps/app.xml"/>'
            . '</Relationships>';
    }

    /**
     * Builds docProps/core.xml metadata.
     *
     * @param string $title Presentation title.
     * @param string $subject Course name.
     * @return string
     */
    protected static function build_core_props_xml(string $title, string $subject): string {
        $now = gmdate('Y-m-d\TH:i:s\Z');
        return '<' . '?xml version="1.0" encoding="UTF-8" standalone="yes"?' . '>'
            . '<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" '
            . 'xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" '
            . 'xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
            . '<dc:title>' . self::xml_escape(core_text::substr($title, 0, 120)) . '</dc:title>'
            . '<dc:subject>' . self::xml_escape(core_text::substr($subject, 0, 120)) . '</dc:subject>'
            . '<dc:creator>Course Design Free</dc:creator>'
            . '<dcterms:created xsi:type="dcterms:W3CDTF">' . $now . '</dcterms:created>'
            . '<dcterms:modified xsi:type="dcterms:W3CDTF">' . $now . '</dcterms:modified>'
            . '</cp:coreProperties>';
    }

    /**
     * Builds docProps/app.xml metadata.
     *
     * @param int $slidecount Slide count.
     * @return string
     */
    protected static function build_app_props_xml(int $slidecount): string {
        return '<' . '?xml version="1.0" encoding="UTF-8" standalone="yes"?' . '>'
            . '<Properties xmlns="http://schemas.openxmlformats.org/officeDocument/2006/extended-properties">'
            . '<Application>Course Design Free</Application>'
            . '<Slides>' . $slidecount . '</Slides>'
            . '</Properties>';
    }

    /**
     * Builds ppt/presentation.xml referencing all slides and master.
     *
     * @param int $slidecount Number of slides.
     * @return string
     */
    protected static function build_presentation_xml(int $slidecount): string {
        $sldidlist = '';
        for ($i = 1; $i <= $slidecount; $i++) {
            $id = 255 + $i;
            $rid = $i + 1;
            $sldidlist .= '<p:sldId id="' . $id . '" r:id="rId' . $rid . '"/>';
        }

        return '<' . '?xml version="1.0" encoding="UTF-8" standalone="yes"?' . '>'
            . '<p:presentation xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" '
            . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" '
            . 'xmlns:p="http://schemas.openxmlformats.org/presentationml/2006/main">'
            . '<p:sldMasterIdLst><p:sldMasterId id="2147483648" r:id="rId1"/></p:sldMasterIdLst>'
            . '<p:sldIdLst>' . $sldidlist . '</p:sldIdLst>'
            . '<p:sldSz cx="' . self::SLIDE_WIDTH . '" cy="' . self::SLIDE_HEIGHT . '" type="screen16x9"/>'
            . '<p:notesSz cx="' . self::SLIDE_HEIGHT . '" cy="' . self::SLIDE_WIDTH . '"/>'
            . '</p:presentation>';
    }

    /**
     * Builds ppt/_rels/presentation.xml.rels.
     *
     * @param int $slidecount Number of slides.
     * @return string
     */
    protected static function build_presentation_rels_xml(int $slidecount): string {
        $rel = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $pkg = 'http://schemas.openxmlformats.org/package/2006/relationships';
        $items = '<Relationship Id="rId1" Type="' . $rel . '/slideMaster" Target="slideMasters/slideMaster1.xml"/>';
        for ($i = 1; $i <= $slidecount; $i++) {
            $rid = $i + 1;
            $items .= '<Relationship Id="rId' . $rid . '" Type="' . $rel . '/slide" '
                . 'Target="slides/slide' . $i . '.xml"/>';
        }
        $themerid = $slidecount + 2;
        $items .= '<Relationship Id="rId' . $themerid . '" Type="' . $rel . '/theme" Target="theme/theme1.xml"/>';

        return '<' . '?xml version="1.0" encoding="UTF-8" standalone="yes"?' . '>'
            . '<Relationships xmlns="' . $pkg . '">' . $items . '</Relationships>';
    }

    /**
     * Builds minimal OOXML theme1.xml.
     *
     * @return string
     */
    protected static function build_theme_xml(): string {
        return '<' . '?xml version="1.0" encoding="UTF-8" standalone="yes"?' . '>'
            . '<a:theme xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" name="CourseTheme">'
            . '<a:themeElements>'
            . '<a:clrScheme name="Course">'
            . '<a:dk1><a:sysClr val="windowText" lastClr="1D2125"/></a:dk1>'
            . '<a:lt1><a:sysClr val="window" lastClr="FFFFFF"/></a:lt1>'
            . '<a:dk2><a:srgbClr val="0F4C81"/></a:dk2>'
            . '<a:lt2><a:srgbClr val="F4F7FA"/></a:lt2>'
            . '<a:accent1><a:srgbClr val="0F6CBF"/></a:accent1>'
            . '<a:accent2><a:srgbClr val="1E88E5"/></a:accent2>'
            . '<a:accent3><a:srgbClr val="2A9D8F"/></a:accent3>'
            . '<a:accent4><a:srgbClr val="E9C46A"/></a:accent4>'
            . '<a:accent5><a:srgbClr val="E76F51"/></a:accent5>'
            . '<a:accent6><a:srgbClr val="6C757D"/></a:accent6>'
            . '<a:hlink><a:srgbClr val="0F6CBF"/></a:hlink>'
            . '<a:folHlink><a:srgbClr val="0A4C8A"/></a:folHlink>'
            . '</a:clrScheme>'
            . '<a:fontScheme name="CourseFonts">'
            . '<a:majorFont><a:latin typeface="Calibri"/><a:ea typeface=""/><a:cs typeface=""/></a:majorFont>'
            . '<a:minorFont><a:latin typeface="Calibri"/><a:ea typeface=""/><a:cs typeface=""/></a:minorFont>'
            . '</a:fontScheme>'
            . '<a:fmtScheme name="CourseFmt">'
            . '<a:fillStyleLst><a:solidFill><a:schemeClr val="phClr"/></a:solidFill></a:fillStyleLst>'
            . '<a:lnStyleLst><a:ln w="9525"><a:solidFill><a:schemeClr val="phClr"/></a:solidFill></a:ln></a:lnStyleLst>'
            . '<a:effectStyleLst><a:effectStyle><a:effectLst/></a:effectStyle></a:effectStyleLst>'
            . '<a:bgFillStyleLst><a:solidFill><a:schemeClr val="phClr"/></a:solidFill></a:bgFillStyleLst>'
            . '</a:fmtScheme>'
            . '</a:themeElements>'
            . '</a:theme>';
    }

    /**
     * Builds minimal slideMaster1.xml.
     *
     * @return string
     */
    protected static function build_slide_master_xml(): string {
        return '<' . '?xml version="1.0" encoding="UTF-8" standalone="yes"?' . '>'
            . '<p:sldMaster xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" '
            . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" '
            . 'xmlns:p="http://schemas.openxmlformats.org/presentationml/2006/main">'
            . '<p:cSld><p:bg><p:bgRef idx="1001"><a:schemeClr val="lt1"/></p:bgRef></p:bg>'
            . '<p:spTree>'
            . '<p:nvGrpSpPr><p:cNvPr id="1" name=""/><p:cNvGrpSpPr/><p:nvPr/></p:nvGrpSpPr>'
            . '<p:grpSpPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="0" cy="0"/>'
            . '<a:chOff x="0" y="0"/><a:chExt cx="0" cy="0"/></a:xfrm></p:grpSpPr>'
            . '</p:spTree></p:cSld>'
            . '<p:clrMap bg1="lt1" tx1="dk1" bg2="lt2" tx2="dk2" accent1="accent1" '
            . 'accent2="accent2" accent3="accent3" accent4="accent4" accent5="accent5" '
            . 'accent6="accent6" hlink="hlink" folHlink="folHlink"/>'
            . '<p:sldLayoutIdLst><p:sldLayoutId id="2147483649" r:id="rId1"/></p:sldLayoutIdLst>'
            . '</p:sldMaster>';
    }

    /**
     * Builds slideMaster1.xml.rels.
     *
     * @return string
     */
    protected static function build_slide_master_rels_xml(): string {
        $rel = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $pkg = 'http://schemas.openxmlformats.org/package/2006/relationships';
        return '<' . '?xml version="1.0" encoding="UTF-8" standalone="yes"?' . '>'
            . '<Relationships xmlns="' . $pkg . '">'
            . '<Relationship Id="rId1" Type="' . $rel . '/slideLayout" Target="../slideLayouts/slideLayout1.xml"/>'
            . '<Relationship Id="rId2" Type="' . $rel . '/theme" Target="../theme/theme1.xml"/>'
            . '</Relationships>';
    }

    /**
     * Builds minimal blank slideLayout1.xml.
     *
     * @return string
     */
    protected static function build_slide_layout_xml(): string {
        return '<' . '?xml version="1.0" encoding="UTF-8" standalone="yes"?' . '>'
            . '<p:sldLayout xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" '
            . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" '
            . 'xmlns:p="http://schemas.openxmlformats.org/presentationml/2006/main" type="blank" preserve="1">'
            . '<p:cSld name="Blank"><p:spTree>'
            . '<p:nvGrpSpPr><p:cNvPr id="1" name=""/><p:cNvGrpSpPr/><p:nvPr/></p:nvGrpSpPr>'
            . '<p:grpSpPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="0" cy="0"/>'
            . '<a:chOff x="0" y="0"/><a:chExt cx="0" cy="0"/></a:xfrm></p:grpSpPr>'
            . '</p:spTree></p:cSld>'
            . '<p:clrMapOvr><a:masterClrMapping/></p:clrMapOvr>'
            . '</p:sldLayout>';
    }

    /**
     * Builds slideLayout1.xml.rels.
     *
     * @return string
     */
    protected static function build_slide_layout_rels_xml(): string {
        $rel = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $pkg = 'http://schemas.openxmlformats.org/package/2006/relationships';
        return '<' . '?xml version="1.0" encoding="UTF-8" standalone="yes"?' . '>'
            . '<Relationships xmlns="' . $pkg . '">'
            . '<Relationship Id="rId1" Type="' . $rel . '/slideMaster" Target="../slideMasters/slideMaster1.xml"/>'
            . '</Relationships>';
    }

    /**
     * Builds slides/slideN.xml.rels.
     *
     * @return string
     */
    protected static function build_slide_rels_xml(): string {
        $rel = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $pkg = 'http://schemas.openxmlformats.org/package/2006/relationships';
        return '<' . '?xml version="1.0" encoding="UTF-8" standalone="yes"?' . '>'
            . '<Relationships xmlns="' . $pkg . '">'
            . '<Relationship Id="rId1" Type="' . $rel . '/slideLayout" Target="../slideLayouts/slideLayout1.xml"/>'
            . '</Relationships>';
    }

    /**
     * Builds a styled OOXML slide XML string.
     *
     * @param array $slide Slide data ({type, title, subtitle, bullets, footer}).
     * @param int $slidenum 1-based slide index.
     * @param int $total Total number of slides.
     * @return string
     */
    protected static function build_slide_xml(array $slide, int $slidenum, int $total): string {
        $type = (string) ($slide['type'] ?? 'content');
        $title = self::xml_escape((string) ($slide['title'] ?? ''));
        $subtitle = self::xml_escape((string) ($slide['subtitle'] ?? ''));
        $footer = self::xml_escape((string) ($slide['footer'] ?? ''));
        $bullets = is_array($slide['bullets'] ?? null) ? $slide['bullets'] : [];

        $shapes = '';
        if ($type === 'cover') {
            $shapes .= self::rect_shape(2, 0, 0, self::SLIDE_WIDTH, self::SLIDE_HEIGHT, '0F4C81');
            $shapes .= self::rect_shape(3, 0, 5600000, self::SLIDE_WIDTH, 160000, '38BDF8');
            $shapes .= self::text_shape(
                4,
                900000,
                950000,
                10392000,
                700000,
                [$subtitle],
                2000,
                'BAE6FD',
                true
            );
            $shapes .= self::text_shape(
                5,
                900000,
                1850000,
                10392000,
                2500000,
                [$title],
                3600,
                'FFFFFF',
                true
            );
            $shapes .= self::text_shape(
                6,
                900000,
                5950000,
                10392000,
                600000,
                [$footer],
                1500,
                'E2E8F0',
                false
            );
        } else {
            $shapes .= self::rect_shape(2, 0, 0, self::SLIDE_WIDTH, self::SLIDE_HEIGHT, 'F8FAFC');
            $shapes .= self::rect_shape(3, 0, 0, self::SLIDE_WIDTH, 1180000, '0F4C81');
            $shapes .= self::rect_shape(4, 0, 1180000, self::SLIDE_WIDTH, 70000, '1E88E5');
            $shapes .= self::text_shape(5, 650000, 220000, 10892000, 760000, [$title], 2600, 'FFFFFF', true);

            if ($subtitle !== '') {
                $shapes .= self::text_shape(6, 650000, 1380000, 10892000, 520000, [$subtitle], 1700, '0F4C81', true);
                $bodytop = 1980000;
                $bodyheight = 4150000;
            } else {
                $bodytop = 1480000;
                $bodyheight = 4650000;
            }

            $shapes .= self::rect_shape(7, 650000, $bodytop - 60000, 10892000, $bodyheight, 'FFFFFF', 'CBD5E1');
            $cleanbullets = [];
            foreach (array_slice($bullets, 0, 8) as $b) {
                $bstr = trim((string) $b);
                if ($bstr !== '') {
                    $cleanbullets[] = '• ' . self::xml_escape(core_text::substr($bstr, 0, 220));
                }
            }
            if (empty($cleanbullets)) {
                $cleanbullets[] = '• ' . $title;
            }
            $shapes .= self::text_shape(
                8, 900000, $bodytop + 100000, 10392000, $bodyheight - 220000, $cleanbullets, 1800, '1E293B'
            );

            $foottext = $footer !== '' ? "{$footer}   |   {$slidenum} / {$total}" : "{$slidenum} / {$total}";
            $shapes .= self::text_shape(9, 650000, 6280000, 10892000, 380000, [$foottext], 1200, '64748B');
        }

        return '<' . '?xml version="1.0" encoding="UTF-8" standalone="yes"?' . '>'
            . '<p:sld xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" '
            . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" '
            . 'xmlns:p="http://schemas.openxmlformats.org/presentationml/2006/main">'
            . '<p:cSld><p:spTree>'
            . '<p:nvGrpSpPr><p:cNvPr id="1" name=""/><p:cNvGrpSpPr/><p:nvPr/></p:nvGrpSpPr>'
            . '<p:grpSpPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="0" cy="0"/>'
            . '<a:chOff x="0" y="0"/><a:chExt cx="0" cy="0"/></a:xfrm></p:grpSpPr>'
            . $shapes
            . '</p:spTree></p:cSld>'
            . '<p:clrMapOvr><a:masterClrMapping/></p:clrMapOvr>'
            . '</p:sld>';
    }

    /**
     * Creates a filled rectangle shape node.
     *
     * @param int $id Shape ID.
     * @param int $x X EMU.
     * @param int $y Y EMU.
     * @param int $cx Width EMU.
     * @param int $cy Height EMU.
     * @param string $fillhex 6-char hex fill color.
     * @param string|null $borderhex Optional 6-char border hex.
     * @return string
     */
    protected static function rect_shape(
        int $id,
        int $x,
        int $y,
        int $cx,
        int $cy,
        string $fillhex,
        ?string $borderhex = null
    ): string {
        $ln = $borderhex !== null
            ? '<a:ln w="12700"><a:solidFill><a:srgbClr val="' . $borderhex . '"/></a:solidFill></a:ln>'
            : '<a:ln><a:noFill/></a:ln>';

        return '<p:sp>'
            . '<p:nvSpPr><p:cNvPr id="' . $id . '" name="Rect' . $id . '"/><p:cNvSpPr/><p:nvPr/></p:nvSpPr>'
            . '<p:spPr><a:xfrm><a:off x="' . $x . '" y="' . $y . '"/><a:ext cx="' . $cx . '" cy="' . $cy . '"/></a:xfrm>'
            . '<a:prstGeom prst="rect"><a:avLst/></a:prstGeom>'
            . '<a:solidFill><a:srgbClr val="' . $fillhex . '"/></a:solidFill>'
            . $ln
            . '</p:spPr>'
            . '<p:txBody><a:bodyPr/><a:lstStyle/><a:p/></p:txBody>'
            . '</p:sp>';
    }

    /**
     * Creates a text box shape node with paragraphs.
     *
     * @param int $id Shape ID.
     * @param int $x X EMU.
     * @param int $y Y EMU.
     * @param int $cx Width EMU.
     * @param int $cy Height EMU.
     * @param string[] $lines Already XML-escaped text paragraphs.
     * @param int $fontsize Font size in hundredths of a point (e.g. 1800 = 18pt).
     * @param string $colorhex Text hex color.
     * @param bool $bold Bold text flag.
     * @return string
     */
    protected static function text_shape(
        int $id,
        int $x,
        int $y,
        int $cx,
        int $cy,
        array $lines,
        int $fontsize,
        string $colorhex,
        bool $bold = false
    ): string {
        $battr = $bold ? ' b="1"' : '';
        $paras = '';
        foreach ($lines as $line) {
            $paras .= '<a:p><a:pPr><a:spcAft><a:spcPts val="800"/></a:spcAft></a:pPr>'
                . '<a:r><a:rPr lang="es-PE" sz="' . $fontsize . '"' . $battr . ' dirty="0">'
                . '<a:solidFill><a:srgbClr val="' . $colorhex . '"/></a:solidFill>'
                . '</a:rPr><a:t>' . $line . '</a:t></a:r>'
                . '</a:p>';
        }
        if ($paras === '') {
            $paras = '<a:p/>';
        }

        return '<p:sp>'
            . '<p:nvSpPr><p:cNvPr id="' . $id . '" name="Text' . $id . '"/><p:cNvSpPr txBox="1"/><p:nvPr/></p:nvSpPr>'
            . '<p:spPr><a:xfrm><a:off x="' . $x . '" y="' . $y . '"/><a:ext cx="' . $cx . '" cy="' . $cy . '"/></a:xfrm>'
            . '<a:prstGeom prst="rect"><a:avLst/></a:prstGeom><a:noFill/></p:spPr>'
            . '<p:txBody><a:bodyPr wrap="square" rtlCol="0"/><a:lstStyle/>' . $paras . '</p:txBody>'
            . '</p:sp>';
    }
}

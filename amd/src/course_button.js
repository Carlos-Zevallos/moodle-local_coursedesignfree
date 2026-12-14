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
 * AMD module to render the "USAR PLANTILLA" button and enable drag-and-drop
 * logo boxes inside the welcome banner.
 *
 * @module     local_coursedesignfree/course_button
 * @copyright  2026 Carlos Zevallos
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
define(['core/notification'], function(Notification) {
    /**
     * Ensures both logo boxes sit side-by-side on top and the welcome text sits below them
     * when logos are enabled, or hides the logo row when disabled.
     *
     * @param {Boolean} logosEnabled Whether institutional/school logos are enabled
     */
    function normalizeWelcomeRowLayout(logosEnabled) {
        const welcomes = document.querySelectorAll('.local-coursedesignfree-welcome');
        for (let w = 0; w < welcomes.length; w++) {
            const welcome = welcomes[w];
            const row = welcome.querySelector('.local-cdf-welcome-row');
            if (!row) {
                continue;
            }

            const center = welcome.querySelector('.local-cdf-welcome-center');
            const leftBox = row.querySelector('.local-cdf-logo-left');
            const rightBox = row.querySelector('.local-cdf-logo-right');

            if (center) {
                center.classList.remove('col-12', 'col-md');
                center.style.flex = '';
                center.style.width = '100%';
                if (center.parentNode === row) {
                    row.parentNode.insertBefore(center, row.nextSibling);
                }
            }

            if (logosEnabled === false) {
                row.style.display = 'none';
                continue;
            }

            if (leftBox && rightBox) {
                if (leftBox.parentNode !== row) {
                    row.appendChild(leftBox);
                }
                if (rightBox.parentNode !== row) {
                    row.appendChild(rightBox);
                }
                const leftovers = row.querySelectorAll('.col-12, .col-md-auto');
                for (let k = 0; k < leftovers.length; k++) {
                    if (leftovers[k] !== center && leftovers[k].parentNode === row) {
                        row.removeChild(leftovers[k]);
                    }
                }
            }

            row.classList.remove('row');
            row.style.display = 'flex';
            row.style.flexWrap = 'wrap';
            row.style.alignItems = 'center';
            row.style.justifyContent = 'space-between';
            row.style.gap = '1rem';
            row.style.marginBottom = '1rem';

            const boxes = row.querySelectorAll('.local-cdf-logo-box');
            for (let j = 0; j < boxes.length; j++) {
                boxes[j].style.width = '160px';
                boxes[j].style.height = '120px';
                boxes[j].style.display = 'flex';
                boxes[j].style.alignItems = 'center';
                boxes[j].style.justifyContent = 'center';
                boxes[j].style.flex = '0 0 160px';
                boxes[j].style.overflow = 'hidden';
                boxes[j].style.backgroundColor = '#ffffff';
                const img = boxes[j].querySelector('img');
                if (img) {
                    img.style.width = '100%';
                    img.style.height = '100%';
                    img.style.objectFit = 'contain';
                    img.style.display = 'block';
                }
            }
        }
    }

    /**
     * Shows a Moodle notification error dialog.
     *
     * @param {String} message Error message
     */
    function showError(message) {
        Notification.alert('', message, '');
    }

    /**
     * Attaches drag-and-drop and click-to-upload handlers to welcome logo boxes.
     *
     * @param {Object} cfg Configuration object
     */
    function initLogoBoxes(cfg) {
        if (!cfg || !cfg.canEditLogos || !cfg.uploadUrl) {
            return;
        }
        const boxes = document.querySelectorAll('.local-coursedesignfree-welcome .local-cdf-logo-box[data-slot]');
        for (let i = 0; i < boxes.length; i++) {
            (function(box) {
                if (box.getAttribute('data-cdf-bound') === '1') {
                    return;
                }
                box.setAttribute('data-cdf-bound', '1');
                box.classList.add('local-cdf-logo-editable');
                box.setAttribute('title', cfg.dropHint || '');

                const activityEl = box.closest('li.activity[id^="module-"], li[data-id]');
                let cmid = null;
                if (activityEl) {
                    const dataId = activityEl.getAttribute('data-id');
                    if (dataId) {
                        cmid = parseInt(dataId, 10);
                    } else if (activityEl.id && activityEl.id.indexOf('module-') === 0) {
                        cmid = parseInt(activityEl.id.replace('module-', ''), 10);
                    }
                }
                if (!cmid || isNaN(cmid)) {
                    return;
                }

                const fileInput = document.createElement('input');
                fileInput.type = 'file';
                fileInput.accept = 'image/png,image/jpeg,image/gif,image/webp';
                fileInput.style.display = 'none';
                box.parentNode.appendChild(fileInput);

                const uploadFile = function(file) {
                    if (!file || !file.type || file.type.indexOf('image/') !== 0) {
                        showError(cfg.invalidImage || 'Please select a valid image file.');
                        return;
                    }
                    box.classList.add('local-cdf-logo-uploading');
                    const fd = new FormData();
                    fd.append('courseid', String(cfg.courseId));
                    fd.append('cmid', String(cmid));
                    fd.append('slot', box.getAttribute('data-slot'));
                    fd.append('sesskey', cfg.sesskey);
                    fd.append('logo', file);

                    window.fetch(cfg.uploadUrl, {
                        method: 'POST',
                        body: fd,
                        credentials: 'same-origin'
                    }).then(function(resp) {
                        return resp.json();
                    }).then(function(data) {
                        box.classList.remove('local-cdf-logo-uploading');
                        if (!data || !data.ok || !data.url) {
                            showError((data && data.error) ? data.error : (cfg.invalidImage || 'Error uploading logo.'));
                            return;
                        }
                        while (box.firstChild) {
                            box.removeChild(box.firstChild);
                        }
                        const img = document.createElement('img');
                        img.src = data.url;
                        img.className = 'local-cdf-logo-img';
                        img.style.width = '100%';
                        img.style.height = '100%';
                        img.style.objectFit = 'contain';
                        img.style.display = 'block';
                        box.appendChild(img);
                    }).catch(function() {
                        box.classList.remove('local-cdf-logo-uploading');
                        showError(cfg.invalidImage || 'Error uploading logo.');
                    });
                };

                box.addEventListener('click', function(ev) {
                    ev.preventDefault();
                    fileInput.click();
                });

                fileInput.addEventListener('change', function() {
                    if (fileInput.files && fileInput.files[0]) {
                        uploadFile(fileInput.files[0]);
                    }
                });

                box.addEventListener('dragover', function(ev) {
                    ev.preventDefault();
                    ev.stopPropagation();
                    box.classList.add('local-cdf-logo-dragover');
                });

                box.addEventListener('dragleave', function(ev) {
                    ev.preventDefault();
                    ev.stopPropagation();
                    box.classList.remove('local-cdf-logo-dragover');
                });

                box.addEventListener('drop', function(ev) {
                    ev.preventDefault();
                    ev.stopPropagation();
                    box.classList.remove('local-cdf-logo-dragover');
                    if (ev.dataTransfer && ev.dataTransfer.files && ev.dataTransfer.files[0]) {
                        uploadFile(ev.dataTransfer.files[0]);
                    }
                });
            })(boxes[i]);
        }
    }

    return {
        /**
         * Injects the "USAR PLANTILLA" action button and binds welcome logo boxes.
         *
         * @param {String} applyUrl URL to local/coursedesignfree/apply.php
         * @param {String} buttonLabel Label for the button
         * @param {Object} extraCfg Optional logo upload config
         */
        init: function(applyUrl, buttonLabel, extraCfg) {
            const logosEnabled = !(extraCfg && extraCfg.logosEnabled === false);
            normalizeWelcomeRowLayout(logosEnabled);
            initLogoBoxes(extraCfg);

            if (!applyUrl || document.getElementById('local-coursedesignfree-btn')) {
                return;
            }

            const btn = document.createElement('a');
            btn.id = 'local-coursedesignfree-btn';
            btn.href = applyUrl;
            btn.className = 'btn btn-primary local-coursedesignfree-btn ml-2 ms-2 text-nowrap';
            btn.setAttribute('role', 'button');

            const icon = document.createElement('i');
            icon.className = 'icon fa fa-magic fa-fw';
            icon.setAttribute('aria-hidden', 'true');
            btn.appendChild(icon);
            btn.appendChild(document.createTextNode(' ' + buttonLabel));

            const target = document.querySelector('#page-header .header-actions-container')
                || document.querySelector('#page-header [data-region="header-actions"]')
                || document.querySelector('#page-header .d-flex');

            if (target) {
                const wrapper = document.createElement('div');
                wrapper.className = 'header-action ml-2 ms-2 local-coursedesignfree-action';
                wrapper.appendChild(btn);
                target.appendChild(wrapper);
                return;
            }

            const courseContent = document.querySelector('#region-main .course-content')
                || document.querySelector('#region-main');
            if (courseContent) {
                const bar = document.createElement('div');
                bar.className = 'local-coursedesignfree-bar mb-3 text-right text-end';
                bar.appendChild(btn);
                courseContent.insertBefore(bar, courseContent.firstChild);
            }
        },

        /**
         * Normalizes the welcome banner layout for all course viewers.
         *
         * @param {Boolean} logosEnabled Whether logos are enabled
         */
        initWelcomeLayout: function(logosEnabled) {
            normalizeWelcomeRowLayout(logosEnabled !== false);
        },

        /**
         * Reloads the apply page when the user picks a different saved template.
         *
         * @param {String} baseUrl Base URL without templateid
         */
        initTemplateSwitcher: function(baseUrl) {
            const select = document.querySelector('select[data-coursedesignfree-selector="1"]');
            if (!select) {
                return;
            }
            select.addEventListener('change', function() {
                const sep = baseUrl.indexOf('?') === -1 ? '?' : '&';
                window.location.href = baseUrl + sep + 'templateid=' + encodeURIComponent(select.value);
            });
        }
    };
});

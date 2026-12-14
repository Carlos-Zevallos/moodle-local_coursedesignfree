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
 * AMD module for rendering multi-teacher Tabs or Tiles on courses using
 * the built-in topics layout.
 *
 * @module     local_coursedesignfree/multiteacher_view
 * @copyright  2026 Carlos Zevallos
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
define([], function() {
    /**
     * Collects Moodle section DOM nodes keyed by section number.
     *
     * @return {Object} Map of sectionNumber -> HTMLElement
     */
    function collectSections() {
        const map = {};
        const nodes = document.querySelectorAll('#region-main li.section[id^="section-"], #region-main li[data-sectionid]');
        for (let i = 0; i < nodes.length; i++) {
            const el = nodes[i];
            const numAttr = el.getAttribute('data-number');
            let num = null;
            if (numAttr !== null && numAttr !== '') {
                num = parseInt(numAttr, 10);
            } else if (el.id && el.id.indexOf('section-') === 0) {
                num = parseInt(el.id.replace('section-', ''), 10);
            }
            if (num !== null && !isNaN(num)) {
                map[num] = el;
            }
        }
        return map;
    }

    /**
     * Resolves initial teacher index from URL hash (#section-N) or sessionStorage.
     *
     * @param {Array} groups Teacher group list
     * @param {String} storageKey sessionStorage key
     * @param {Number} defaultIndex Fallback index
     * @return {Number}
     */
    function resolveInitialIndex(groups, storageKey, defaultIndex) {
        const hash = window.location.hash || '';
        if (hash.indexOf('#section-') === 0) {
            const secNum = parseInt(hash.replace('#section-', ''), 10);
            if (!isNaN(secNum)) {
                for (let i = 0; i < groups.length; i++) {
                    if (secNum >= groups[i].startsection && secNum <= groups[i].endsection) {
                        return i;
                    }
                }
            }
        }
        try {
            const saved = window.sessionStorage.getItem(storageKey);
            if (saved !== null) {
                const idx = parseInt(saved, 10);
                if (!isNaN(idx) && idx >= 0 && idx < groups.length) {
                    return idx;
                }
            }
        } catch (e) {
            // Ignore storage restrictions.
        }
        return defaultIndex;
    }

    /**
     * Builds the child week/unit tabs inside the active teacher container.
     *
     * @param {Object} group Teacher group
     * @param {Object} sectionMap Map of section elements
     * @param {Object} strings Localized labels
     * @return {HTMLElement}
     */
    function buildWeekPills(group, sectionMap, strings) {
        const bar = document.createElement('ul');
        bar.className = 'nav nav-pills local-cdf-week-pills mb-3';
        bar.setAttribute('role', 'tablist');

        let activeWeek = 1;

        function applyWeekFilter(weekNum) {
            activeWeek = weekNum;
            const links = bar.querySelectorAll('a.nav-link');
            for (let b = 0; b < links.length; b++) {
                const wVal = parseInt(links[b].getAttribute('data-week'), 10);
                if (wVal === activeWeek) {
                    links[b].classList.add('active');
                    links[b].setAttribute('aria-selected', 'true');
                } else {
                    links[b].classList.remove('active');
                    links[b].setAttribute('aria-selected', 'false');
                }
            }

            for (let s = group.startsection; s <= group.endsection; s++) {
                const secEl = sectionMap[s];
                if (!secEl) {
                    continue;
                }
                if (s === group.mainsection) {
                    secEl.style.display = 'none';
                } else {
                    const currentWeek = s - group.mainsection;
                    secEl.style.display = (activeWeek === 0 || activeWeek === currentWeek) ? '' : 'none';
                }
            }
        }

        const totalChildren = group.endsection - group.mainsection;
        const isUnits = group.substructuretype === 'units';
        const prefix = isUnits ? (strings.unitlabelprefix || 'Unit') : (strings.weeklabelprefix || 'Week');
        for (let w = 1; w <= totalChildren; w++) {
            (function(childNum) {
                const li = document.createElement('li');
                li.className = 'nav-item mr-1 me-1 mb-1';
                const wLink = document.createElement('a');
                wLink.href = '#';
                wLink.className = 'nav-link py-1 px-2';
                wLink.setAttribute('role', 'tab');
                wLink.setAttribute('data-week', String(childNum));
                wLink.appendChild(document.createTextNode(prefix + ' ' + childNum));
                wLink.addEventListener('click', function(ev) {
                    ev.preventDefault();
                    applyWeekFilter(childNum);
                });
                li.appendChild(wLink);
                bar.appendChild(li);
            })(w);
        }

        const allLi = document.createElement('li');
        allLi.className = 'nav-item mr-1 me-1 mb-1';
        const allLink = document.createElement('a');
        allLink.href = '#';
        allLink.className = 'nav-link py-1 px-2';
        allLink.setAttribute('role', 'tab');
        allLink.setAttribute('data-week', '0');
        const allLabel = isUnits ? (strings.allunits || 'All') : (strings.allweeks || 'All');
        allLink.appendChild(document.createTextNode(allLabel));
        allLink.addEventListener('click', function(ev) {
            ev.preventDefault();
            applyWeekFilter(0);
        });
        allLi.appendChild(allLink);
        bar.appendChild(allLi);

        applyWeekFilter(1);
        return bar;
    }

    return {
        /**
         * Initializes multi-teacher Tabs or Tiles UI.
         *
         * @param {Number} courseId Course ID
         * @param {String} mode 'tabs' or 'tiles'
         * @param {Array} groups Teacher group descriptors
         * @param {Object} strings Localized labels
         */
        init: function(courseId, mode, groups, strings) {
            if (!groups || groups.length < 2) {
                return;
            }
            if (document.getElementById('local-cdf-multiteacher-nav')) {
                return;
            }

            const courseContent = document.querySelector('#region-main .course-content');
            if (!courseContent) {
                return;
            }

            const sectionMap = collectSections();
            const firstTeacherSec = sectionMap[groups[0].startsection];
            if (!firstTeacherSec || !firstTeacherSec.parentNode) {
                return;
            }

            const container = document.createElement('div');
            container.id = 'local-cdf-multiteacher-nav';
            container.className = 'local-cdf-multiteacher-nav mb-4';

            const weekBarHost = document.createElement('div');
            weekBarHost.className = 'local-cdf-weekbar-host mt-3';

            const storageKey = 'local_cdm_' + mode + '_' + courseId;

            function hideAllTeacherSections() {
                for (let g = 0; g < groups.length; g++) {
                    for (let s = groups[g].startsection; s <= groups[g].endsection; s++) {
                        if (sectionMap[s]) {
                            sectionMap[s].style.display = 'none';
                        }
                    }
                }
            }

            function showTeacherGroup(index) {
                hideAllTeacherSections();
                const group = groups[index];
                if (!group) {
                    return;
                }
                for (let s = group.startsection; s <= group.endsection; s++) {
                    if (sectionMap[s]) {
                        sectionMap[s].style.display = '';
                    }
                }
                while (weekBarHost.firstChild) {
                    weekBarHost.removeChild(weekBarHost.firstChild);
                }
                weekBarHost.appendChild(buildWeekPills(group, sectionMap, strings));

                try {
                    window.sessionStorage.setItem(storageKey, String(index));
                } catch (e) {
                    // Ignore storage restrictions.
                }
            }

            if (mode === 'tabs') {
                const nav = document.createElement('ul');
                nav.className = 'nav nav-tabs local-cdf-tabs-bar';
                nav.setAttribute('role', 'tablist');

                const tabLinks = [];

                const selectTab = function(idx) {
                    for (let j = 0; j < tabLinks.length; j++) {
                        if (j === idx) {
                            tabLinks[j].classList.add('active');
                            tabLinks[j].setAttribute('aria-selected', 'true');
                        } else {
                            tabLinks[j].classList.remove('active');
                            tabLinks[j].setAttribute('aria-selected', 'false');
                        }
                    }
                    showTeacherGroup(idx);
                };

                for (let i = 0; i < groups.length; i++) {
                    (function(idx, grp) {
                        const li = document.createElement('li');
                        li.className = 'nav-item';

                        const a = document.createElement('a');
                        a.href = '#';
                        a.className = 'nav-link';
                        a.setAttribute('role', 'tab');

                        const icon = document.createElement('i');
                        icon.className = 'icon fa fa-user-circle fa-fw';
                        icon.setAttribute('aria-hidden', 'true');
                        a.appendChild(icon);
                        a.appendChild(document.createTextNode(' ' + grp.fullname));

                        a.addEventListener('click', function(ev) {
                            ev.preventDefault();
                            selectTab(idx);
                        });

                        tabLinks.push(a);
                        li.appendChild(a);
                        nav.appendChild(li);
                    })(i, groups[i]);
                }

                container.appendChild(nav);
                container.appendChild(weekBarHost);
                firstTeacherSec.parentNode.parentNode.insertBefore(container, firstTeacherSec.parentNode);

                selectTab(resolveInitialIndex(groups, storageKey, 0));
            } else {
                const grid = document.createElement('div');
                grid.className = 'local-cdf-tiles-grid';

                const activeHeader = document.createElement('div');
                activeHeader.className = 'local-cdf-tile-active-header d-flex align-items-center justify-content-between mb-3';
                activeHeader.style.display = 'none';

                const activeTitle = document.createElement('h4');
                activeTitle.className = 'mb-0';

                const backBtn = document.createElement('button');
                backBtn.type = 'button';
                backBtn.className = 'btn btn-outline-secondary btn-sm';
                backBtn.appendChild(document.createTextNode(strings.backtotiles || '← Back to tiles'));

                activeHeader.appendChild(activeTitle);
                activeHeader.appendChild(backBtn);

                const showGrid = function() {
                    hideAllTeacherSections();
                    while (weekBarHost.firstChild) {
                        weekBarHost.removeChild(weekBarHost.firstChild);
                    }
                    activeHeader.style.display = 'none';
                    activeHeader.classList.remove('d-flex');
                    grid.style.display = 'grid';
                    try {
                        window.sessionStorage.removeItem(storageKey);
                    } catch (e) {
                        // Ignore.
                    }
                };

                const openTile = function(idx) {
                    grid.style.display = 'none';
                    activeHeader.style.display = '';
                    activeHeader.classList.add('d-flex');
                    while (activeTitle.firstChild) {
                        activeTitle.removeChild(activeTitle.firstChild);
                    }
                    activeTitle.appendChild(document.createTextNode(groups[idx].fullname));
                    showTeacherGroup(idx);
                };

                backBtn.addEventListener('click', showGrid);

                for (let t = 0; t < groups.length; t++) {
                    (function(idx, grp) {
                        const card = document.createElement('div');
                        card.className = 'card local-cdf-tile-card';
                        card.setAttribute('role', 'button');
                        card.setAttribute('tabindex', '0');

                        const body = document.createElement('div');
                        body.className = 'card-body d-flex flex-column justify-content-between';

                        const top = document.createElement('div');
                        const badgeIcon = document.createElement('div');
                        badgeIcon.className = 'local-cdf-tile-icon mb-2';
                        const ic = document.createElement('i');
                        ic.className = 'icon fa fa-th-large fa-2x text-primary';
                        ic.setAttribute('aria-hidden', 'true');
                        badgeIcon.appendChild(ic);

                        const title = document.createElement('h5');
                        title.className = 'card-title mb-2';
                        title.appendChild(document.createTextNode(grp.fullname));

                        const meta = document.createElement('p');
                        meta.className = 'card-text text-muted small mb-3';
                        const childTotal = grp.childcount || (grp.endsection - grp.mainsection);
                        const metaTemplate = (grp.substructuretype === 'units')
                            ? (strings.tilemetaunits || '{count} units')
                            : (strings.tilemetaweeks || '{count} weeks');
                        meta.appendChild(document.createTextNode(metaTemplate.replace('{count}', String(childTotal))));

                        top.appendChild(badgeIcon);
                        top.appendChild(title);
                        top.appendChild(meta);

                        const cta = document.createElement('span');
                        cta.className = 'btn btn-primary btn-sm align-self-start';
                        cta.appendChild(document.createTextNode(strings.opentile || 'Open'));

                        body.appendChild(top);
                        body.appendChild(cta);
                        card.appendChild(body);

                        card.addEventListener('click', function() {
                            openTile(idx);
                        });
                        card.addEventListener('keydown', function(ev) {
                            if (ev.key === 'Enter' || ev.key === ' ') {
                                ev.preventDefault();
                                openTile(idx);
                            }
                        });

                        grid.appendChild(card);
                    })(t, groups[t]);
                }

                container.appendChild(grid);
                container.appendChild(activeHeader);
                container.appendChild(weekBarHost);
                firstTeacherSec.parentNode.parentNode.insertBefore(container, firstTeacherSec.parentNode);

                const initialTile = resolveInitialIndex(groups, storageKey, -1);
                if (initialTile >= 0) {
                    openTile(initialTile);
                } else {
                    showGrid();
                }
            }
        }
    };
});

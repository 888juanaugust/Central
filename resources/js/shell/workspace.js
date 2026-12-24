/*
 * The tab strip of the workspace. Every tab is an iframe of an ordinary panel
 * page, created once and only shown or hidden, so its screen keeps its live
 * state. The list of tabs (not what was typed) is kept per sign-in in
 * localStorage and reopened after a reload; a new sign-in starts from the
 * dashboard alone. A screen already open is brought to the front, never opened
 * twice. At the limit, opening a screen asks before the tab used least recently
 * (never one with unsaved changes) gives way.
 *
 * A module's screens open as a view over the frames, which stay mounted under
 * it. The workspace owns which module is open; every change of the shell's
 * state goes out as one window event, ae-shell, for the menu and the bar. A tab
 * that comes to the front hears of it in its own frame, as ae-tab-shown.
 */
window.aeWorkspace = function (cfg) {
    var stripState = null; // where the tabs stood before the changes of this tick, while an animation is due

    return {
        cfg: cfg,
        labels: cfg.labels,
        tabs: [],
        active: 'dashboard',
        openGroup: null,
        counts: {}, // menu key → how much waits on that screen, as the home's waiting column tells it

        init() {
            var self = this;

            window.aeShell = {
                open: function (url, title) { self.open(url, title); },
                frameChanged: function (win, info) { self.frameChanged(win, info); },
                home: function () { self.activate('dashboard'); },
                group: function (key) { self.group(key); },
                closeGroup: function () { self.closeGroup(); },
                counts: function (map) { self.counts = Object.assign({}, map); },
            };

            this.restore();
            // Once the whole page is wired, so a listener anywhere in it hears the first state.
            this.$nextTick(() => this.announce());
            this.reveal();
            this.openFromHash();
            window.addEventListener('hashchange', function () { self.openFromHash(); });
        },

        isPanelPath(url) {
            return typeof url === 'string' && url.indexOf(this.cfg.home + '/') === 0;
        },

        restore() {
            var saved = null;

            try {
                saved = JSON.parse(window.localStorage.getItem(this.cfg.storageKey) || 'null');
            } catch (error) {
                saved = null;
            }

            // Tabs saved by an earlier sign-in (this user's or another's) are not reopened.
            try {
                Object.keys(window.localStorage)
                    .filter((key) => key.indexOf('ae.tabs.') === 0 && key !== this.cfg.storageKey)
                    .forEach((key) => window.localStorage.removeItem(key));
            } catch (error) {
                // Storage refused: nothing was kept either.
            }

            var tabs = [];

            if (saved && Array.isArray(saved.tabs)) {
                saved.tabs.forEach((tab, index) => {
                    if (tab && this.isPanelPath(tab.url) && tab.id !== 'dashboard' && tabs.length < this.cfg.maxTabs - 1) {
                        tabs.push({ id: String(tab.id), url: tab.url, src: tab.url, title: String(tab.title || this.labels.loading), pinned: false, used: Number(tab.used) || index });
                    }
                });
            }

            tabs.unshift({ id: 'dashboard', url: this.cfg.dashboard, src: this.cfg.dashboard, title: this.labels.dashboard, pinned: true, used: 0 });
            this.tabs = tabs;
            this.active = saved && tabs.some((tab) => tab.id === saved.active) ? saved.active : 'dashboard';
        },

        save() {
            try {
                window.localStorage.setItem(this.cfg.storageKey, JSON.stringify({
                    tabs: this.tabs.filter((tab) => !tab.pinned).map((tab) => ({ id: tab.id, url: tab.url, title: tab.title, used: tab.used })),
                    active: this.active,
                }));
            } catch (error) {
                // Private windows may refuse storage; the tabs then last until the page is closed.
            }
        },

        openFromHash() {
            var match = window.location.hash.match(/(?:^#|&)open=([^&]+)/);

            if (!match) {
                return;
            }

            window.history.replaceState(null, '', window.location.pathname + window.location.search);
            this.open(decodeURIComponent(match[1]));
        },

        open(url, title) {
            if (!this.isPanelPath(url)) {
                return;
            }

            var existing = this.tabFor(url);

            if (existing) {
                this.activate(existing.id);

                return;
            }

            // At the limit a tab gives way only when the person says so: the one used longest ago that holds nothing unsaved.
            if (this.tabs.length >= this.cfg.maxTabs) {
                var spare = this.leastRecent();

                if (!spare) {
                    this.notify(this.labels.full);

                    return;
                }

                if (!window.confirm(this.labels.makeRoom.replace(':title', spare.title)) || !this.close(spare.id)) {
                    return;
                }
            }

            var id = 't' + Date.now().toString(36) + Math.random().toString(36).slice(2, 6);
            this.animateStrip(() => this.tabs.push({ id: id, url: url, src: url, title: title || this.labels.loading, pinned: false, used: Date.now() }));
            this.activate(id);
        },

        // The tab already showing an address. An address without a query is the screen itself: a tab on that
        // screen is it, whatever its list's search or page. One with a query (a filter, a source document) is
        // that address only.
        tabFor(url) {
            var bare = (address) => String(address).split('#')[0].replace(/\/+(?=\?|$)/, '');
            var path = (address) => bare(address).split('?')[0];
            var wanted = bare(url);
            var exact = this.tabs.find((tab) => bare(tab.url) === wanted || bare(tab.src) === wanted);

            if (exact || wanted.indexOf('?') >= 0) {
                return exact || null;
            }

            return this.tabs.find((tab) => path(tab.url) === wanted || path(tab.src) === wanted) || null;
        },

        activate(id) {
            var tab = this.tabs.find((candidate) => candidate.id === id);

            if (tab) {
                tab.used = Date.now();
                this.active = id;
                this.openGroup = null;
                this.leaveSearch();
                this.save();
                this.announce();
                this.reveal();
                this.tellShown();
            }
        },

        // Tells the screen in front that it is in view again. A frame not made yet has nothing to be told.
        tellShown() {
            try {
                this.frameOf(this.active)?.contentWindow.dispatchEvent(new CustomEvent('ae-tab-shown'));
            } catch (error) {
                // A frame that cannot be reached (an error page) goes without.
            }
        },

        // The search's results close when the focus leaves it. A result chosen there opens as a tab, which
        // cancels the navigation that would otherwise have closed them.
        leaveSearch() {
            if (document.activeElement?.closest('.fi-global-search')) {
                document.activeElement.blur();
            }
        },

        // Brings the tab in front into view; a change that slides the tabs does it itself, before they move.
        reveal() {
            if (!stripState) {
                this.$nextTick(() => this.scrollToActive());
            }
        },

        scrollToActive() {
            var tab = this.tabOf(this.active);

            if (tab) {
                tab.scrollIntoView({ block: 'nearest', inline: 'nearest' });
            }
        },

        // The box of a tab in the strip: its button and its close button.
        tabOf(id) {
            return Array.from(this.$refs.strip.querySelectorAll('.ae-tab')).find((tab) => tab.dataset.tab === id) || null;
        },

        // Opens a module's view, or closes it when it is the open one.
        group(key) {
            if (this.openGroup === key) {
                this.closeGroup();

                return;
            }

            var view = this.viewOf(key);

            if (!view) {
                return;
            }

            var filter = view.querySelector('.ae-modmenu-filter');
            filter.value = '';
            this.filterTiles(view);
            this.openGroup = key;
            this.announce();
            this.$nextTick(() => filter.focus());
        },

        // Back to the tab that was in front; the focus returns to the module's button.
        closeGroup() {
            var key = this.openGroup;

            if (key === null) {
                return;
            }

            this.openGroup = null;
            this.announce();
            this.$nextTick(() => {
                // On a narrow screen the module's button is in the closed drawer and takes no focus: the bar's menu button stands in.
                [document.querySelector('[data-group-btn="' + key + '"]'), document.querySelector('.ae-menu-btn')].some((button) => {
                    if (button) {
                        button.focus();
                    }

                    return button !== null && document.activeElement === button;
                });
            });
        },

        viewOf(key) {
            return Array.from(this.$root.querySelectorAll('.ae-modmenu')).find((view) => view.dataset.group === key) || null;
        },

        shownTiles(view) {
            return Array.from(view.querySelectorAll('.ae-tile:not([hidden])'));
        },

        // Leaves the tiles whose name holds the text, and the kinds that still have one.
        filterTiles(view) {
            var text = view.querySelector('.ae-modmenu-filter').value.trim().toLowerCase();

            view.querySelectorAll('.ae-tile').forEach((tile) => {
                tile.hidden = !tile.dataset.name.includes(text);
            });
            view.querySelectorAll('.ae-modmenu-kind').forEach((kind) => {
                kind.hidden = this.shownTiles(kind).length === 0;
            });
            view.querySelector('.ae-modmenu-none').hidden = this.shownTiles(view).length > 0;
        },

        openFirstTile(view) {
            var first = this.shownTiles(view)[0];

            if (first) {
                this.openTile(first);
            }
        },

        openTile(link) {
            var url = new URL(link.href, window.location.href);

            this.closeGroup();
            this.open(url.pathname + url.search, link.querySelector('.ae-tile-label').textContent.trim());
        },

        // Arrow keys move between the tiles in view: left and right in reading order, up and
        // down to the nearest tile of the next row, over the headings between the kinds.
        moveFocus(event) {
            var tiles = this.shownTiles(event.currentTarget);
            var index = tiles.indexOf(document.activeElement);

            if (index < 0 || !['ArrowRight', 'ArrowLeft', 'ArrowDown', 'ArrowUp'].includes(event.key)) {
                return;
            }

            var next;

            if (event.key === 'ArrowRight' || event.key === 'ArrowLeft') {
                next = tiles[index + (event.key === 'ArrowRight' ? 1 : -1)];
            } else {
                var down = event.key === 'ArrowDown';
                var place = (tile) => ({ tile: tile, top: tile.offsetTop, left: tile.offsetLeft });
                var from = place(tiles[index]);
                var beyond = tiles.map(place).filter((spot) => (down ? spot.top > from.top : spot.top < from.top));
                var row = down ? Math.min(...beyond.map((spot) => spot.top)) : Math.max(...beyond.map((spot) => spot.top));
                var nearest = beyond.filter((spot) => spot.top === row)
                    .sort((a, b) => Math.abs(a.left - from.left) - Math.abs(b.left - from.left))[0];
                next = nearest && nearest.tile;
            }

            if (next) {
                event.preventDefault();
                next.focus();
            }
        },

        // The menu key of the screen an address belongs to: the longest known path it starts with.
        screenOf(url) {
            var path = String(url).split(/[?#]/)[0].replace(/\/+$/, '');
            var prefix = Object.keys(this.cfg.paths)
                .filter((candidate) => path === candidate || path.indexOf(candidate + '/') === 0)
                .sort((a, b) => b.length - a.length)[0];

            return prefix === undefined ? null : this.cfg.screens[this.cfg.paths[prefix]] || null;
        },

        // Tells the menu and the bar what is in front.
        announce() {
            var tab = this.tabs.find((candidate) => candidate.id === this.active);
            var screen = tab ? this.screenOf(tab.url) : null;
            var group = screen ? screen.group : null;

            window.dispatchEvent(new CustomEvent('ae-shell', {
                detail: {
                    openGroup: this.openGroup,
                    activeGroup: group,
                    home: this.active === 'dashboard',
                    crumb: {
                        group: group,
                        groupLabel: group === null ? null : this.cfg.groups[group],
                        screen: screen ? screen.label : tab ? tab.title : '',
                    },
                },
            }));
        },

        // The tab to give up for a new one: not the dashboard, not the one in view, nothing unsaved, used longest ago.
        leastRecent() {
            return this.tabs
                .filter((tab) => !tab.pinned && tab.id !== this.active && !this.isDirty(tab.id))
                .sort((a, b) => (a.used || 0) - (b.used || 0))[0] || null;
        },

        isDirty(id) {
            var frame = this.frameOf(id);

            try {
                return !!(frame && frame.contentWindow.aeFrame && frame.contentWindow.aeFrame.isDirty());
            } catch (error) {
                return false;
            }
        },

        // The strip's notices share one id, so a new one takes the place of the last instead of piling up.
        notify(message) {
            if (typeof window.FilamentNotification === 'function') {
                new window.FilamentNotification().id('ae-tab-strip').title(message).info().persistent().send(); // every notice stays until closed
            }
        },

        // A tab opening or closing slides the others into place (workspace-motion.js,
        // when loaded); the change itself never waits for the animation. Changes made
        // together, as when a new tab takes an old one's place, slide once.
        animateStrip(change) {
            var motion = window.aeMotion;
            var strip = this.$refs.strip;

            if (motion && !stripState) {
                stripState = motion.capture(strip);

                if (stripState) {
                    this.$nextTick(() => {
                        this.scrollToActive();
                        motion.play(stripState, strip);
                        stripState = null;
                    });
                }
            }

            return change();
        },

        // The strip is a tablist: arrow keys, Home and End move between tabs and show them.
        stripKey(event) {
            var moves = { ArrowRight: 1, ArrowLeft: -1, Home: 'first', End: 'last' };

            if (!(event.key in moves) || !event.target.matches('.ae-tab-btn')) {
                return;
            }

            var index = this.tabs.findIndex((tab) => tab.id === event.target.parentElement.dataset.tab);
            var move = moves[event.key];
            var next = move === 'first' ? 0 : move === 'last' ? this.tabs.length - 1 : (index + move + this.tabs.length) % this.tabs.length;

            event.preventDefault();
            this.activate(this.tabs[next].id);
            this.$nextTick(() => {
                var target = this.tabOf(this.tabs[next].id);

                if (target) {
                    target.querySelector('.ae-tab-btn').focus();
                }
            });
        },

        frameOf(id) {
            return Array.from(this.$root.querySelectorAll('iframe.ae-frame')).find((frame) => frame.dataset.tab === id) || null;
        },

        close(id) {
            var tab = this.tabs.find((candidate) => candidate.id === id);

            if (!tab || tab.pinned) {
                return false;
            }

            var frame = this.frameOf(id);

            try {
                if (frame && frame.contentWindow.aeFrame && frame.contentWindow.aeFrame.isDirty() && !window.confirm(this.labels.unsaved)) {
                    return false;
                }
            } catch (error) {
                // A frame that cannot answer is closed without asking.
            }

            var index = this.tabs.indexOf(tab);
            this.animateStrip(() => this.tabs.splice(index, 1));

            if (this.active === id) {
                var next = this.tabs[index] || this.tabs[index - 1] || this.tabs[0];
                this.active = next ? next.id : 'dashboard';
                this.tellShown();
            }

            this.save();
            this.announce();
            this.reveal();

            return true;
        },

        frameChanged(win, info) {
            var frame = Array.from(this.$root.querySelectorAll('iframe.ae-frame')).find((candidate) => candidate.contentWindow === win);
            var tab = frame ? this.tabs.find((candidate) => candidate.id === frame.dataset.tab) : null;

            if (!tab) {
                return;
            }

            tab.url = info.url;
            var title = this.cleanTitle(info.title) || tab.title;
            var renamed = title !== tab.title;
            tab.title = title;
            this.save();
            this.announce();

            // Any box that takes a longer name pushes the ones after it along, the tab in front too.
            if (renamed) {
                this.reveal();
            }
        },

        cleanTitle(title) {
            var suffix = ' - ' + this.cfg.brand;
            title = String(title || '').trim();

            return title.endsWith(suffix) ? title.slice(0, -suffix.length) : title;
        },
    };
};

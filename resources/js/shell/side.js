/*
 * The left menu: one named row per module; a click opens that module's screens
 * in the workspace (workspace.js), or closes them again. It folds to its icons,
 * which this browser remembers, and one shared tooltip then names the row under
 * the pointer or the keyboard focus (transitions.dev 17-tooltip): it snaps into
 * place while hidden and travels while shown. Under 1024px the menu is a drawer
 * the bar's menu button opens; the page behind it is out of reach meanwhile.
 */
window.aeSide = function () {
    return {
        // Told by the workspace through the ae-shell event.
        openGroup: null,
        activeGroup: null,
        atHome: false,

        folded: document.documentElement.classList.contains('ae-side-folded'),
        narrow: false,
        drawer: false,
        behind: [], // what the open drawer put out of reach

        init() {
            var query = window.matchMedia('(max-width: 1023.98px)');
            var follow = () => {
                this.narrow = query.matches;
                this.hideTip();

                if (!this.narrow) {
                    this.closeDrawer();
                }
            };

            follow();
            query.addEventListener('change', follow);
        },

        follow(state) {
            this.openGroup = state.openGroup;
            this.activeGroup = state.activeGroup;
            this.atHome = state.home;
        },

        // An open module wins over the one the tab in front belongs to.
        isActive(key) {
            return this.openGroup === null ? this.activeGroup === key : this.openGroup === key;
        },

        isHome() {
            return this.openGroup === null && this.atHome;
        },

        toggle(key) {
            this.hideTip();
            this.closeDrawer();

            if (window.aeShell) {
                window.aeShell.group(key);
            }
        },

        home() {
            this.hideTip();
            this.dismissDrawer();

            if (window.aeShell) {
                window.aeShell.home();
            }
        },

        fold() {
            this.hideTip();
            this.folded = !this.folded;
            document.documentElement.classList.toggle('ae-side-folded', this.folded);

            try {
                window.localStorage.setItem('ae.side.folded', this.folded ? '1' : '0');
            } catch (error) {
                // Private windows may refuse storage; the fold then lasts until the page is closed.
            }
        },

        // The drawer takes the focus itself (x-trap in side.blade.php) once it is open.
        openDrawer() {
            if (!this.narrow || this.drawer) {
                return;
            }

            for (var node = this.$root; node !== document.body; node = node.parentElement) {
                Array.from(node.parentElement.children)
                    .filter((other) => other !== node && !other.inert)
                    .forEach((other) => {
                        other.inert = true;
                        this.behind.push(other);
                    });
            }

            this.drawer = true;
        },

        closeDrawer() {
            this.behind.forEach((other) => { other.inert = false; });
            this.behind = [];
            this.drawer = false;
        },

        // Closed without choosing a module: the focus goes back to the button that opened it.
        dismissDrawer() {
            if (!this.drawer) {
                return;
            }

            this.closeDrawer();
            this.$nextTick(() => document.querySelector('.ae-menu-btn').focus());
        },

        // Escape closes the drawer alone, not the module open behind it.
        escape(event) {
            this.hideTip();

            if (this.drawer) {
                event.stopPropagation();
                this.dismissDrawer();
            }
        },

        tipFor(event) {
            var row = event.target && event.target.closest ? event.target.closest('.ae-side-row[data-tip]') : null;

            // Only the folded menu hides its names; between two rows the bubble stays where it is, ready to travel.
            if (!this.folded || this.narrow || !row) {
                return;
            }

            // Touch has no hover, and a click's focus is not a keyboard visit.
            if (event.pointerType === 'touch' || (event.type === 'focusin' && !row.matches(':focus-visible'))) {
                return;
            }

            var tip = this.$refs.tip;
            var text = tip.firstElementChild;
            var showing = tip.dataset.show === 'true';
            text.textContent = row.dataset.tip;

            var style = getComputedStyle(tip);
            var width = Math.ceil(text.scrollWidth + parseFloat(style.paddingLeft) + parseFloat(style.paddingRight));
            var rect = row.getBoundingClientRect();
            var y = Math.round(rect.top + rect.height / 2 - tip.offsetHeight / 2);

            if (!showing) {
                tip.style.transition = 'none';
                tip.style.width = width + 'px';
                tip.style.setProperty('--tt-y', y + 'px');
                void tip.offsetWidth;
                tip.style.transition = '';
            } else {
                tip.style.width = width + 'px';
                tip.style.setProperty('--tt-y', y + 'px');
            }

            tip.dataset.show = 'true';
        },

        hideTip(event) {
            if (event && event.relatedTarget && this.$refs.menu.contains(event.relatedTarget)) {
                return;
            }

            this.$refs.tip.dataset.show = 'false';
        },
    };
};

/*
 * The icon rail: one button per module; a click opens that module's screens in
 * the workspace (workspace.js), or closes them again. One shared tooltip names
 * the button under the pointer or the keyboard focus (transitions.dev
 * 17-tooltip): it snaps into place while hidden and travels while shown.
 */
window.aeRail = function () {
    return {
        openGroup: null, // told by the workspace through the ae-shell event
        mobile: false,

        tipFor(event) {
            var button = event.target && event.target.closest ? event.target.closest('.ae-rail-btn[data-tip]') : null;

            if (this.mobile) {
                this.hideTip();

                return;
            }

            // Between two buttons the bubble stays where it is, ready to travel.
            if (!button) {
                return;
            }

            // Touch has no hover, and a click's focus is not a keyboard visit.
            if (event.pointerType === 'touch' || (event.type === 'focusin' && !button.matches(':focus-visible'))) {
                return;
            }

            var tip = this.$refs.tip;
            var text = tip.firstElementChild;
            var showing = tip.dataset.show === 'true';
            text.textContent = button.dataset.tip;

            var style = getComputedStyle(tip);
            var width = Math.ceil(text.scrollWidth + parseFloat(style.paddingLeft) + parseFloat(style.paddingRight));
            var rect = button.getBoundingClientRect();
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
            if (event && event.relatedTarget && this.$refs.bar.contains(event.relatedTarget)) {
                return;
            }

            this.$refs.tip.dataset.show = 'false';
        },

        toggle(key) {
            this.hideTip();
            this.close();

            if (window.aeShell) {
                window.aeShell.group(key);
            }
        },

        close() {
            this.mobile = false;
        },

        // The topbar's menu button sits outside the rail; its own click must not close the rail it opens.
        closeUnlessToggle(event) {
            if (event && event.target && event.target.closest && event.target.closest('.ae-menu-btn')) {
                return;
            }

            this.close();
        },

        toggleMobile() {
            this.mobile = !this.mobile;
        },

        home() {
            this.close();

            if (window.aeShell) {
                window.aeShell.home();
            }
        },
    };
};

/*
 * Runs on every signed-in panel page. Inside a workspace tab (an iframe) it
 * hides the shell chrome, opens links to other screens as new tabs instead of
 * leaving the tab, reports the tab's title and address, and answers whether
 * the tab holds unsaved changes. On the workspace itself it turns every panel
 * link into a tab.
 */
(function () {
    var cfg = window.aeShellConfig || {};
    var framed = window.self !== window.top;

    function markFramed() {
        if (framed) {
            document.documentElement.classList.add('ae-framed');
        }
    }

    markFramed();

    // Navigating inside a tab swaps the <html> attributes for the new page's; mark it again before it paints.
    document.addEventListener('livewire:navigating', function (event) {
        if (event.detail && typeof event.detail.onSwap === 'function') {
            event.detail.onSwap(markFramed);
        }
    });
    document.addEventListener('livewire:navigated', markFramed);

    // The theme is picked in the workspace's user menu; every open tab follows at once.
    if (framed) {
        window.addEventListener('storage', function (event) {
            if (event.key === 'filament:theme:mode' && event.newValue) {
                window.dispatchEvent(new CustomEvent('theme-changed', { detail: event.newValue }));
            }
        });
    }

    function clean(path) {
        path = String(path || '').replace(/\/+$/, '');

        return path === '' ? '/' : path;
    }

    var home = clean(cfg.home);

    // A session that ended inside a tab signs in again at the top, not inside the tab; a tab sent
    // to the workspace itself (a page of another company, refused and reloaded) reloads the whole
    // workspace rather than opening a second one inside the tab.
    if (framed && ((cfg.login && clean(location.pathname) === clean(cfg.login)) || clean(location.pathname) === home)) {
        window.top.location.replace(location.href);

        return;
    }

    // A screen's Cancel goes back in history when the page has a referrer. A tab's first
    // page was opened by the workspace, so going back would take the whole browser tab off
    // the workspace (to a blank page). There the page forgets its referrer, and Cancel
    // falls back to the screen's own list, inside the tab.
    if (framed) {
        try {
            var referrer = document.referrer ? new URL(document.referrer) : null;

            if (referrer && (referrer.origin !== location.origin || clean(referrer.pathname) === home)) {
                Object.defineProperty(document, 'referrer', { configurable: true, get: function () { return ''; } });
            }
        } catch (error) {
            // An unreadable referrer is left as it is.
        }
    }

    function screenOf(path) {
        path = clean(path);
        var best = null;
        var bestLength = -1;
        var paths = cfg.paths || {};

        Object.keys(paths).forEach(function (prefix) {
            if ((path === prefix || path.indexOf(prefix + '/') === 0) && prefix.length > bestLength) {
                best = paths[prefix];
                bestLength = prefix.length;
            }
        });

        if (best === null && cfg.dashboard && path === clean(cfg.dashboard)) {
            best = 'dashboard';
        }

        return best;
    }

    // The address of the screen a page belongs to: its list, the longest known prefix of the path.
    function listOf(path) {
        path = clean(path);
        var best = null;

        Object.keys(cfg.paths || {}).forEach(function (prefix) {
            if ((path === prefix || path.indexOf(prefix + '/') === 0) && (best === null || prefix.length > best.length)) {
                best = prefix;
            }
        });

        return best;
    }

    function panelUrl(href) {
        var url;

        try {
            url = new URL(href, location.href);
        } catch (error) {
            return null;
        }

        if (url.origin !== location.origin) {
            return null;
        }

        if (url.pathname !== home && url.pathname.indexOf(home + '/') !== 0) {
            return null;
        }

        return url;
    }

    function shell() {
        try {
            return framed ? window.parent.aeShell : window.aeShell;
        } catch (error) {
            return null;
        }
    }

    function leavesThisTab(url) {
        if (framed) {
            var target = screenOf(url.pathname);
            var current = screenOf(location.pathname);

            if (target === null) {
                return clean(url.pathname) !== clean(location.pathname);
            }

            return target !== current;
        }

        // On the workspace itself, every other panel page opens as a tab.
        return clean(location.pathname) === home && clean(url.pathname) !== home;
    }

    function openAsTab(url) {
        var target = shell();

        if (!target || typeof target.open !== 'function') {
            return false;
        }

        target.open(url.pathname + url.search + url.hash);

        return true;
    }

    document.addEventListener('click', function (event) {
        if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
            return;
        }

        var link = event.target && event.target.closest ? event.target.closest('a[href]') : null;

        // A module's tiles open their own tabs and close its view.
        if (!link || link.target === '_blank' || link.hasAttribute('download') || link.closest('.ae-side, .ae-modmenu')) {
            return;
        }

        var url = panelUrl(link.href);

        if (url && leavesThisTab(url) && openAsTab(url)) {
            event.preventDefault();
            event.stopPropagation();
        }
    }, true);

    document.addEventListener('livewire:navigate', function (event) {
        var destination = event.detail && event.detail.url;
        var url = destination ? panelUrl(destination.href || destination) : null;

        // Inside a tab, a way back to the workspace (a Cancel whose previous page was the
        // workspace that opened the tab) goes to the screen's own list instead, in the tab.
        if (framed && url && clean(url.pathname) === home) {
            var list = listOf(location.pathname);

            if (list && list !== clean(location.pathname) && window.Livewire) {
                event.preventDefault();
                event.stopImmediatePropagation();
                window.Livewire.navigate(list);

                return;
            }
        }

        if (url && leavesThisTab(url) && openAsTab(url)) {
            event.preventDefault();
            event.stopImmediatePropagation();
        }
    });

    function report() {
        var target = shell();

        if (framed && target && typeof target.frameChanged === 'function') {
            target.frameChanged(window, { url: location.pathname + location.search, title: document.title });
        }
    }

    document.addEventListener('livewire:navigated', report);
    window.addEventListener('load', report);

    // A form's fields settle in the browser after the server sent them: an amount takes its
    // thousands mask ("150.000" where the server sent 150000). Against the server's hash an
    // untouched form would then read as edited, and its tab would not close without asking.
    // So the form as it stands once the page has settled, and again after each save, is
    // what "unsaved" is measured against; the server's own hash is never touched.
    var baselines = new WeakMap();
    var typed = false;

    ['input', 'change', 'keydown', 'paste'].forEach(function (type) {
        document.addEventListener(type, function (event) {
            // Into the page's own form: a search box, a filter or a dialog's form (which goes with its dialog) is no unsaved work.
            if (event.isTrusted && event.target instanceof Element && event.target.closest('form') && !event.target.closest('.fi-modal')) {
                typed = true;
            }
        }, true);
    });

    function snapshot(component) {
        if (component && component.$wire) {
            baselines.set(component, JSON.stringify(component.$wire.data));
        }
    }

    function settleAll() {
        if (window.Livewire && !typed) {
            window.Livewire.all().forEach(snapshot);
        }
    }

    function listen() {
        window.Livewire.hook('commit', function (payload) {
            var wire = payload.component && payload.component.$wire;
            var before = wire ? wire.savedDataHash : null;

            payload.succeed(function () {
                setTimeout(function () {
                    // A new hash from the server means the form was just saved or reset.
                    if (wire && wire.savedDataHash !== before) {
                        snapshot(payload.component);
                        typed = false; // saved: what was typed is kept
                    }
                }, 600);
            });
        });
    }

    if (window.Livewire) {
        listen();
    } else {
        document.addEventListener('livewire:init', listen);
    }

    window.addEventListener('load', function () {
        setTimeout(settleAll, 1200);
    });
    document.addEventListener('livewire:navigated', function () {
        typed = false;
        setTimeout(settleAll, 1200);
    });

    window.aeFrame = {
        // Whether a form on the page holds changes nobody saved: against the settled form when
        // there is one, else the test Filament's unsaved-changes alert uses (the saved hash).
        isDirty: function () {
            try {
                if (!window.Livewire) {
                    return typed;
                }

                var tracked = window.Livewire.all().filter(function (component) {
                    var wire = component.$wire;

                    return wire && typeof wire.savedDataHash === 'string' && wire.savedDataHash !== '';
                });

                // A page whose form Filament does not track (a page of its own) counts as changed once someone typed on it.
                if (tracked.length === 0) {
                    return typed;
                }

                return tracked.some(function (component) {
                    var wire = component.$wire;
                    var now = JSON.stringify(wire.data);
                    var base = baselines.get(component);

                    if (base !== undefined) {
                        return now !== base;
                    }

                    return window.jsMd5 ? window.jsMd5(now.replace(/\\/g, '')) !== wire.savedDataHash : typed;
                });
            } catch (error) {
                return false;
            }
        },
    };
})();

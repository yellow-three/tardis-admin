import imageCrop from './image-crop.js';

/**
 * Tardis core script.
 *
 * Loaded as a plain script before Livewire starts Alpine, so everything here
 * registers through whenAlpine(): immediately if Alpine is already running, on
 * `alpine:init` otherwise. The server hands it the page's data in
 * the #tardis-boot JSON block (see components/theme-boot.blade.php).
 *
 * The public surface for plugins is window.Tardis; the stores behind it
 * (`theme`, `toasts`) are internal and may change between major versions.
 */
(function () {
    'use strict';

    // wire:navigate can re-execute body scripts; run the core only once so
    // theme/toast listeners and Alpine registrations do not pile up per hop.
    if (window.__tardisCore === true) {
        return;
    }
    window.__tardisCore = true;

    var boot = readBoot();
    // Kept for plugins written against 0.1, which read the global directly.
    window.__TARDIS__ = boot;
    var listeners = {};

    // The server writes the page data as a JSON block (components/theme-boot),
    // which needs no CSP nonce; a page from an older layout may still set the
    // global itself.
    function readBoot() {
        var element = document.getElementById('tardis-boot');

        if (element) {
            try {
                return JSON.parse(element.textContent) || {};
            } catch (error) {
                console.error('[tardis] the page data block is not valid JSON', error);
            }
        }

        return window.__TARDIS__ || {};
    }

    function whenAlpine(callback) {
        if (window.Alpine) {
            callback(window.Alpine);

            return;
        }

        document.addEventListener('alpine:init', function () {
            callback(window.Alpine);
        });
    }

    function emit(name, detail) {
        (listeners[name] || []).slice().forEach(function (listener) {
            try {
                listener(detail);
            } catch (error) {
                console.error('[tardis] listener for "' + name + '" failed', error);
            }
        });
    }

    // ---------------------------------------------------------------- theme --

    function themeStore() {
        var data = boot.theme || {};
        var timer = null;

        return {
            mode: data.mode || 'dark',
            light: data.light || 'tardis-light',
            dark: data.dark || 'tardis-dark',
            themes: data.themes || [],

            get availableThemes() {
                return this.themes;
            },

            get lightThemes() {
                return this.themes.filter(function (t) { return t.scheme === 'light'; });
            },

            get darkThemes() {
                return this.themes.filter(function (t) { return t.scheme === 'dark'; });
            },

            get applied() {
                if (this.mode === 'system') {
                    return window.matchMedia('(prefers-color-scheme: dark)').matches ? this.dark : this.light;
                }

                return this.mode === 'dark' ? this.dark : this.light;
            },

            init: function () {
                var store = this;

                this.apply();

                window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', function () {
                    if (store.mode === 'system') {
                        store.apply();
                    }
                });
            },

            apply: function () {
                document.documentElement.setAttribute('data-theme', this.applied);
                emit('theme-changed', { mode: this.mode, applied: this.applied });
            },

            setMode: function (mode) {
                this.mode = mode;
                this.changed({ mode: mode });
            },

            setLight: function (name) {
                this.light = name;
                this.changed({ light: name });
            },

            setDark: function (name) {
                this.dark = name;
                this.changed({ dark: name });
            },

            toggle: function () {
                this.setMode(this.applied === this.dark || this.mode === 'dark' ? 'light' : 'dark');
            },

            // light -> dark -> system -> light
            cycle: function () {
                var order = ['light', 'dark', 'system'];

                this.setMode(order[(order.indexOf(this.mode) + 1) % order.length]);
            },

            // Apply at once, then tell the server (debounced). A failed save is
            // not worth interrupting the user for: the choice still holds for this page.
            changed: function (patch) {
                var store = this;

                this.apply();

                if (!data.persist || !data.saveUrl) {
                    return;
                }

                store.pending = Object.assign(store.pending || {}, patch);
                clearTimeout(timer);

                timer = setTimeout(function () {
                    var body = store.pending;
                    store.pending = null;

                    fetch(data.saveUrl, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': data.csrf,
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                        credentials: 'same-origin',
                        body: JSON.stringify(body),
                    }).catch(function () {});
                }, 250);
            },
        };
    }

    // ---------------------------------------------------------------- toasts --

    function toastsStore() {
        var nextId = 1;

        return {
            items: [],

            show: function (message, options) {
                options = options || {};

                var toast = {
                    id: nextId++,
                    message: String(message),
                    type: options.type || 'info',
                    timeout: options.timeout === undefined ? 5000 : options.timeout,
                };

                this.items.push(toast);

                if (toast.timeout > 0) {
                    var store = this;
                    setTimeout(function () { store.dismiss(toast.id); }, toast.timeout);
                }

                return toast.id;
            },

            dismiss: function (id) {
                this.items = this.items.filter(function (toast) { return toast.id !== id; });
            },
        };
    }


    // ---------------------------------------------------------------- builder layout helpers --

    function builderLayout() {
        return {
            dragging: null,
            dragOver: null,

            startDrag(field, index) {
                this.dragging = { field: field, index: index };
            },

            endDrag() {
                this.dragging = null;
                this.dragOver = null;
            },

            dragEnter(index) {
                this.dragOver = index;
            },

            drop(targetIndex, items, updateCallback) {
                if (this.dragging === null) {
                    return;
                }
                const from = this.dragging.index;
                const to = targetIndex;
                if (from === to) {
                    this.endDrag();
                    return;
                }
                const arr = items.slice();
                const [moved] = arr.splice(from, 1);
                arr.splice(to, 0, moved);
                updateCallback(arr);
                this.endDrag();
            },

            setColSpan(field, span, updateCallback) {
                const s = Math.max(1, Math.min(6, parseInt(span) || 1));
                updateCallback(field, s);
            },

            incSpan(field, current, updateCallback) {
                this.setColSpan(field, (current || 1) + 1, updateCallback);
            },

            decSpan(field, current, updateCallback) {
                this.setColSpan(field, (current || 1) - 1, updateCallback);
            },
        };
    }


    // ------------------------------------------------------ command palette --

    // Ctrl+K / ⌘K opens it anywhere in the panel; the entries come from the
    // JSON block the server rendered (components/command-palette).
    function commandPalette() {
        return {
            open: false,
            query: '',
            active: 0,
            entries: [],

            init() {
                var block = this.$el.querySelector('[data-palette-entries]');

                try {
                    this.entries = block ? JSON.parse(block.textContent) || [] : [];
                } catch (error) {
                    this.entries = [];
                }

                this.$watch('query', () => { this.active = 0; });
            },

            get results() {
                var terms = this.query.toLowerCase().split(/\s+/).filter(Boolean);

                if (terms.length === 0) {
                    return this.entries.slice(0, 8);
                }

                return this.entries.filter(function (entry) {
                    var text = (entry.title + ' ' + entry.group + ' ' + entry.keywords).toLowerCase();

                    return terms.every(function (term) { return text.indexOf(term) !== -1; });
                }).slice(0, 20);
            },

            shortcut(event) {
                if ((event.ctrlKey || event.metaKey) && !event.altKey && event.key.toLowerCase() === 'k') {
                    event.preventDefault();
                    this.open ? this.close() : this.show();
                }
            },

            show() {
                this.open = true;
                this.query = '';
                this.active = 0;
                this.$nextTick(() => this.$refs.input.focus());
            },

            close() {
                this.open = false;
            },

            navigate(event) {
                var last = this.results.length - (this.query.trim() === '' ? 1 : 0);

                if (event.key === 'Escape') {
                    event.preventDefault();
                    this.close();
                } else if (event.key === 'ArrowDown') {
                    event.preventDefault();
                    this.active = Math.min(this.active + 1, last);
                } else if (event.key === 'ArrowUp') {
                    event.preventDefault();
                    this.active = Math.max(this.active - 1, 0);
                } else if (event.key === 'Enter') {
                    event.preventDefault();
                    this.active < this.results.length ? this.go(this.results[this.active]) : this.search();
                }
            },

            searchUrl() {
                return this.$root.dataset.searchUrl + '?query=' + encodeURIComponent(this.query.trim());
            },

            go(entry) {
                this.close();
                window.Livewire && window.Livewire.navigate ? window.Livewire.navigate(entry.url) : (window.location.href = entry.url);
            },

            search() {
                if (this.query.trim() !== '') {
                    this.go({ url: this.searchUrl() });
                }
            },
        };
    }

    // ---------------------------------------------------- coordinates map --

    // The field's Leaflet script is deferred and may arrive after Alpine starts
    // (or after a wire:navigate), so init() waits for window.L instead of
    // assuming it. Without Leaflet the two number inputs keep working.
    function coordinatesMap(config) {
        var options = config || {};
        var poll = null;
        var map = null;
        var marker = null;
        var editable = !options.disabled && !options.readonly;

        return {
            init: function () {
                var component = this;
                var attempts = 0;

                // The map container is in the DOM before Alpine starts, but the
                // x-ref of a child is registered after this element's init(), so
                // the element is looked up by its data attribute instead.
                var ready = function () {
                    if (window.L) {
                        component.build();

                        return true;
                    }

                    return false;
                };

                if (ready()) {
                    return;
                }

                poll = setInterval(function () {
                    if (ready() || ++attempts >= 100) {
                        clearInterval(poll);
                        poll = null;
                    }
                }, 100);
            },

            destroy: function () {
                clearInterval(poll);

                if (map) {
                    map.remove();
                }

                map = null;
                marker = null;
            },

            find: function (name) {
                return this.$el.querySelector('[data-tardis-coordinates-'+name+']');
            },

            build: function () {
                var container = this.find('map');

                if (!window.L || !container || map) {
                    return;
                }

                var point = this.point();
                var center = point || this.center();

                map = window.L.map(container).setView(center, Number(options.zoom) || 13);

                window.L.tileLayer(options.tiles, {
                    attribution: options.attribution || '',
                    maxZoom: 19,
                }).addTo(map);

                if (point) {
                    this.place(point);
                }

                if (editable) {
                    var component = this;

                    map.on('click', function (event) {
                        component.write(event.latlng.lat, event.latlng.lng);
                    });
                }

                container.setAttribute('data-map-ready', 'true');
            },

            center: function () {
                var center = options.center;

                if (!Array.isArray(center) || center.length < 2) {
                    return [41.0082, 28.9784];
                }

                return [Number(center[0]), Number(center[1])];
            },

            point: function () {
                var latInput = this.find('lat');
                var lngInput = this.find('lng');
                var lat = this.number(latInput && latInput.value);
                var lng = this.number(lngInput && lngInput.value);

                return this.valid(lat, lng) ? [lat, lng] : null;
            },

            number: function (value) {
                if (value === null || value === undefined || value === '') {
                    return null;
                }

                var number = Number(value);

                return isFinite(number) ? number : null;
            },

            valid: function (lat, lng) {
                return lat !== null && lng !== null
                    && lat >= -90 && lat <= 90
                    && lng >= -180 && lng <= 180;
            },

            followInputs: function () {
                var point = this.point();

                if (map && point) {
                    this.place(point);
                }
            },

            place: function (point) {
                if (!window.L) {
                    return;
                }

                if (!marker) {
                    var component = this;

                    // A CSS marker, not Leaflet's image default: the package
                    // serves no marker PNGs, and a real marker can be dragged.
                    marker = window.L.marker(point, {
                        draggable: editable,
                        icon: window.L.divIcon({
                            className: '',
                            html: '<span class="block h-4 w-4 rounded-full border-2 border-white bg-primary shadow"></span>',
                            iconSize: [16, 16],
                            iconAnchor: [8, 8],
                        }),
                    }).addTo(map);

                    if (editable) {
                        marker.on('dragend', function () {
                            var latlng = marker.getLatLng();

                            component.write(latlng.lat, latlng.lng);
                        });
                    }
                } else {
                    marker.setLatLng(point);
                }
            },

            write: function (lat, lng) {
                if (!editable || !this.valid(lat, lng)) {
                    return;
                }

                var roundedLat = Math.round(lat * 1e6) / 1e6;
                var roundedLng = Math.round(lng * 1e6) / 1e6;

                // Update the controls at once, then Livewire so the value is
                // saved in the same "lat,lng" format the inputs already use.
                this.find('lat').value = String(roundedLat);
                this.find('lng').value = String(roundedLng);
                this.place([roundedLat, roundedLng]);
                this.$wire.set(options.model + '.lat', roundedLat);
                this.$wire.set(options.model + '.lng', roundedLng);
            },
        };
    }

    whenAlpine(function (Alpine) {
        Alpine.data('commandPalette', commandPalette);
        Alpine.data('tardisImageCrop', imageCrop);
        Alpine.store('theme', themeStore());
        Alpine.store('toasts', toastsStore());
        Alpine.data('builderLayout', builderLayout);
        Alpine.data('tardisCoordinatesMap', coordinatesMap);
    });

    // The sidebar is part of the layout, which Livewire does not render again.
    // It is read from this page's own address, so the active item stays marked.
    var menuRequest = null;

    window.addEventListener('tardis-menu-changed', function () {
        if (menuRequest) {
            menuRequest.abort();
        }

        menuRequest = new AbortController();

        fetch(window.location.href, { credentials: 'same-origin', signal: menuRequest.signal })
            .then(function (response) {
                return response.ok ? response.text() : '';
            })
            .then(function (html) {
                var fresh = new DOMParser().parseFromString(html, 'text/html').getElementById('tardis-sidebar-menu');
                var menu = document.getElementById('tardis-sidebar-menu');

                if (fresh && menu) {
                    menu.innerHTML = fresh.innerHTML;
                }
            })
            .catch(function () {
                // Superseded by a newer change, or offline: the next page load shows it.
            });
    });

    // Escape closes the top dialog the way a click beside it does. Dialogs drawn
    // by the server have no script of their own; one that closes itself (an
    // Alpine flag) has no close control in its backdrop and is left alone.
    document.addEventListener('keydown', function (event) {
        if (event.key !== 'Escape' || event.defaultPrevented) {
            return;
        }

        var dialogs = document.querySelectorAll('.modal.modal-open');
        var backdrop = dialogs.length ? dialogs[dialogs.length - 1].querySelector(':scope > .modal-backdrop') : null;

        if (backdrop) {
            (backdrop.querySelector('button') || backdrop).click();
        }
    });

    // Livewire components can raise a toast with $this->dispatch('tardis-toast', message: '...', type: 'success').
    window.addEventListener('tardis-toast', function (event) {
        var detail = event.detail || {};

        window.Tardis.toast(detail.message || '', detail);
    });

    document.addEventListener('livewire:navigated', function () {
        emit('navigate', { url: window.location.href });
    });

    // ----------------------------------------------------------- public API --

    window.Tardis = {
        version: boot.version || '0',

        /** Register an Alpine component: Tardis.component('chart', () => ({ ... })) */
        component: function (name, definition) {
            whenAlpine(function (Alpine) {
                Alpine.data(name, definition);
            });
        },

        /** Subscribe to 'ready', 'navigate' or 'theme-changed'. */
        on: function (name, listener) {
            (listeners[name] = listeners[name] || []).push(listener);

            if (name === 'ready' && document.readyState !== 'loading') {
                listener({});
            }
        },

        /** Open the command palette, as Ctrl+K does. */
        palette: function () {
            window.dispatchEvent(new CustomEvent('tardis-palette'));
        },

        toast: function (message, options) {
            if (window.Alpine && window.Alpine.store('toasts')) {
                return window.Alpine.store('toasts').show(message, options);
            }

            console.info('[tardis] toast:', message);
        },

        /** The theme currently applied to the page. */
        get theme() {
            return document.documentElement.getAttribute('data-theme');
        },

        csrf: function () {
            return ((boot.theme || {}).csrf) || (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
        },
    };

    document.addEventListener('DOMContentLoaded', function () {
        emit('ready', {});
    });
})();

/**
 * Geo Controller GPS extension
 *
 * @link              https://wpgeocontroller.com/
 * @since             1.0.0
 * @version           2.2.0
 * @package           CF_Geoplugin_GPS
 * @author            INFINITUM FORM
 * Originally developed by Ivijan-Stefan Stipic.
 * @license           GPL-2.0+
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 2 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program; if not, write to the Free Software
 * Foundation, Inc., 51 Franklin St, Fifth Floor, Boston, MA  02110-1301  USA
 */

(function () {
    'use strict';

    const config = window.CFGEO_GPS;
    if (!config) {
        return;
    }

    const actions = {
        start: 'cf_geoplugin_gps_start',
        set: 'cf_geoplugin_gps_set',
        clear: 'cf_geoplugin_gps_clear',
    };
    let mapsLoading;
    let positionExpires = Date.now() + Number(config.position_valid_for) * 1000;

    function withTimeout(promise, milliseconds) {
        let timer;
        const deadline = new Promise((resolve, reject) => {
            timer = window.setTimeout(() => reject(new Error('timeout')), milliseconds);
        });
        return Promise.race([promise, deadline]).finally(() => window.clearTimeout(timer));
    }

    async function post(action, fields = {}) {
        const url = new URL(config.ajax_url, window.location.href);
        if (url.origin !== window.location.origin || url.protocol !== 'https:') {
            throw new Error('request_error');
        }

        const controller = new AbortController();
        const timer = window.setTimeout(() => controller.abort(), 8000);
        try {
            const body = new URLSearchParams(Object.assign({ action }, fields));
            const response = await fetch(url.href, {
                method: 'POST',
                mode: 'same-origin',
                credentials: 'same-origin',
                cache: 'no-store',
                redirect: 'error',
                referrerPolicy: 'same-origin',
                body,
                signal: controller.signal,
            });
            const json = response.ok ? await response.json() : null;
            if (!json || !json.success) {
                throw new Error('request_error');
            }
            return json.data;
        } finally {
            window.clearTimeout(timer);
        }
    }

    async function checkPermission() {
        if (navigator.permissions && navigator.permissions.query) {
            const permission = await withTimeout(navigator.permissions.query({ name: 'geolocation' }), 2000).catch(() => null);
            if (permission && permission.state === 'denied') {
                throw new Error('denied');
            }
        }
    }

    async function devicePosition() {
        if (!window.isSecureContext || !navigator.geolocation) {
            throw new Error('unsupported');
        }
        await checkPermission();
        const { coords } = await withTimeout(new Promise((resolve, reject) => {
            navigator.geolocation.getCurrentPosition(
                resolve,
                (error) => reject(new Error(['unavailable', 'denied', 'unavailable', 'timeout'][error.code] || 'unavailable')),
                { enableHighAccuracy: true, timeout: 10000, maximumAge: 0 }
            );
        }), 18000);
        const { latitude, longitude, accuracy, altitude, altitudeAccuracy } = coords;
        if (!Number.isFinite(latitude) || Math.abs(latitude) > 90 || !Number.isFinite(longitude) || Math.abs(longitude) > 180) {
            throw new Error('unavailable');
        }
        const position = { latitude, longitude };
        if (Number.isFinite(accuracy) && accuracy >= 0) {
            position.accuracy = accuracy;
        }
        if (Number.isFinite(altitude)) {
            position.altitude = altitude;
            if (Number.isFinite(altitudeAccuracy) && altitudeAccuracy >= 0) {
                position.altitude_accuracy = altitudeAccuracy;
            }
        }
        return position;
    }

    function googleMaps() {
        return window.google && window.google.maps;
    }

    function mapsApiScript() {
        return Array.from(document.querySelectorAll('script[src]')).find((script) => {
            const url = new URL(script.src, document.baseURI);
            return ['maps.googleapis.com', 'maps.google.com'].includes(url.hostname) && url.pathname === '/maps/api/js';
        });
    }

    function waitForMaps() {
        return new Promise((resolve, reject) => {
            const started = Date.now();
            const check = () => {
                const maps = googleMaps();
                if (maps && (maps.importLibrary || maps.Geocoder)) {
                    resolve(maps);
                } else if (Date.now() - started >= 8000) {
                    reject(new Error('geocoder_error'));
                } else {
                    window.setTimeout(check, 50);
                }
            };
            check();
        });
    }

    function loadMaps() {
        if (mapsLoading) {
            return mapsLoading;
        }
        const maps = googleMaps();
        if (maps && (maps.importLibrary || maps.Geocoder)) {
            return Promise.resolve(maps);
        }
        if (mapsApiScript()) {
            return waitForMaps();
        }

        mapsLoading = new Promise((resolve, reject) => {
            const callback = '__cfgpGpsMapsReady';
            if (window[callback]) {
                reject(new Error('geocoder_error'));
                return;
            }
            const url = new URL('https://maps.googleapis.com/maps/api/js');
            url.search = new URLSearchParams({ key: config.key, loading: 'async', v: 'weekly', callback }).toString();
            const script = document.createElement('script');
            script.src = url.href;
            script.async = true;
            const nonceScript = document.querySelector('script[nonce]');
            if (nonceScript) {
                script.nonce = nonceScript.nonce;
            }
            window[callback] = () => {
                delete window[callback];
                resolve(googleMaps());
            };
            script.addEventListener('error', () => {
                delete window[callback];
                script.remove();
                reject(new Error('geocoder_error'));
            }, { once: true });
            document.head.appendChild(script);
        }).catch((error) => {
            mapsLoading = undefined;
            throw error;
        });
        return mapsLoading;
    }

    function addressFields(result) {
        const components = new Map();
        for (const component of Array.isArray(result.address_components) ? result.address_components : []) {
            if (!component || !Array.isArray(component.types)) {
                continue;
            }
            for (const type of component.types) {
                if (!components.has(type)) {
                    components.set(type, component);
                }
            }
        }
        const text = (value, limit = 128) => {
            if (typeof value !== 'string') {
                return undefined;
            }
            const trimmed = value.trim();
            return trimmed && trimmed.length <= limit && !/[\u0000-\u001f\u007f]/.test(trimmed) ? trimmed : undefined;
        };
        const name = (type, short = false, limit) => {
            const component = components.get(type);
            return component && text(component[short ? 'short_name' : 'long_name'], limit);
        };
        const cityTypes = ['locality', 'postal_town', 'sublocality_level_1', 'administrative_area_level_3'];
        const cityType = cityTypes.find((type) => name(type));
        const region = name('administrative_area_level_1');
        const countryCode = (name('country', true, 2) || '').toUpperCase();
        const postalCode = name('postal_code', false, 24);
        const postalSuffix = name('postal_code_suffix', false, 12);
        return {
            address: text(result.formatted_address, 512),
            country: name('country'),
            country_code: config.country_codes.includes(countryCode) ? countryCode : undefined,
            region,
            region_code: name('administrative_area_level_1', true, 24),
            state: region,
            district: name('administrative_area_level_2'),
            city: name(cityType),
            city_code: name(cityType, true),
            postcode: postalCode && postalSuffix ? postalCode + '-' + postalSuffix : postalCode,
            street: name('route'),
            street_number: name('street_number', false, 24),
        };
    }

    async function reverseGeocode(position) {
        const maps = await withTimeout(loadMaps(), 10000);
        const library = maps.importLibrary ? await withTimeout(maps.importLibrary('geocoding'), 8000) : maps;
        const location = { lat: position.latitude, lng: position.longitude };
        const response = await withTimeout(new library.Geocoder().geocode({ location }), 8000);
        if (!response || !Array.isArray(response.results) || !response.results[0]) {
            throw new Error('geocoder_error');
        }
        const fields = addressFields(response.results[0]);
        return Object.fromEntries(Object.entries(fields).filter((entry) => entry[1] !== undefined));
    }

    function updateShortcodes(fields, fromGoogle) {
        for (const slot of document.querySelectorAll('[data-cfgp-gps-field]')) {
            const field = slot.dataset.cfgpGpsField;
            if (!Object.prototype.hasOwnProperty.call(fields, field)) {
                continue;
            }
            slot.textContent = String(fields[field]);
            if (fromGoogle) {
                const attribution = document.createElement('span');
                attribution.className = 'cfgp-gps-attribution';
                attribution.setAttribute('translate', 'no');
                attribution.textContent = 'Google Maps';
                slot.append(' ', attribution);
                slot.classList.add('cfgp-gps-attributed');
            }
        }
    }

    function publishCorrections(fields, source) {
        const aliases = [window.cfgeo, window.wp && window.wp.geo, window.cf && window.cf.geoplugin];
        const existing = aliases.find((geo) => geo && typeof geo === 'object');
        const fromGoogle = source === 'google_maps';
        updateShortcodes(fields, fromGoogle);
        for (const geo of new Set(aliases)) {
            if (geo && typeof geo === 'object') {
                Object.assign(geo, fields);
            }
        }
        config.result = Object.assign({}, config.result, existing, fields);
        for (const field of Object.keys(fields)) {
            config.sources[field] = source;
        }
        const event = fromGoogle ? 'cfgp-gps:address' : 'cfgp-gps:location';
        const corrections = Object.assign({}, config.position, fields);
        document.dispatchEvent(new CustomEvent(event, { detail: corrections }));
    }

    function renderAddress(fields) {
        const card = document.getElementById('cfgp-gps-address');
        const text = fields.address || [fields.street, fields.street_number, fields.city || fields.city_code, fields.district, fields.region || fields.region_code, fields.postcode, fields.country || fields.country_code].filter(Boolean).join(', ');
        if (!card || !text) {
            throw new Error('geocoder_error');
        }
        card.querySelector('[data-cfgp-gps-address]').textContent = text;
        card.hidden = false;
        publishCorrections(fields, 'google_maps');
    }

    function init() {
        const controls = document.getElementById('cfgp-gps-controls');
        if (!controls) {
            return;
        }
        const preloader = document.getElementById('cf-geoplugin-gps-preloader');
        const status = controls.querySelector('[data-cfgp-gps-status]');
        const locate = controls.querySelector('[data-cfgp-gps="locate"]');
        const clear = controls.querySelector('[data-cfgp-gps="clear"]');
        const active = controls.querySelector('[data-cfgp-gps-active]');
        const inactive = controls.querySelector('[data-cfgp-gps-inactive]');
        const googleNotice = controls.querySelector('[data-cfgp-gps-google]');
        let busy = false;
        let denied = false;
        let reloading = false;
        config.sources = {};
        controls.hidden = false;

        function showPreloader(show) {
            if (preloader) {
                preloader.classList.toggle('hidden', !show);
                preloader.hidden = !show;
            }
        }

        function activate(position) {
            inactive.hidden = true;
            active.hidden = false;
            clear.hidden = false;
            locate.hidden = !config.key;
            config.position = position;
            publishCorrections(position, 'device');
        }

        async function act(event) {
            const clearing = event.currentTarget === clear;
            if (busy || reloading || (denied && !clearing)) {
                return;
            }
            busy = true;
            locate.disabled = clear.disabled = true;
            controls.setAttribute('aria-busy', 'true');
            status.textContent = '';

            try {
                if (clearing) {
                    showPreloader(true);
                    const session = await post(actions.start);
                    await post(actions.clear, { nonce: session.nonce });
                    reloading = true;
                    window.location.reload();
                    return;
                }

                // A page may still be open after an administrator disables GPS.
                await post(actions.start, { check: '1' });
                if (!config.position.gps || Date.now() >= positionExpires) {
                    const position = await devicePosition();
                    showPreloader(true);
                    const session = await post(actions.start);
                    const data = { nonce: session.nonce };
                    for (const [field, value] of Object.entries(position)) {
                        data['data[' + field + ']'] = value;
                    }
                    const saved = await post(actions.set, data);
                    positionExpires = Date.now() + Number(saved.valid_for) * 1000;
                    activate(Object.assign(position, { gps: 1 }));
                } else {
                    await checkPermission();
                }

                if (config.key) {
                    showPreloader(true);
                    try {
                        renderAddress(await reverseGeocode(config.position));
                        locate.hidden = googleNotice.hidden = true;
                    } catch (error) {
                        status.textContent = config.label.geocoder_error;
                    }
                }
            } catch (error) {
                denied = denied || error.message === 'denied';
                status.textContent = config.label[error.message] || config.label.request_error;
            } finally {
                showPreloader(false);
                locate.disabled = reloading || denied;
                clear.disabled = reloading;
                controls.removeAttribute('aria-busy');
                busy = false;
            }
        }

        if (config.position.gps) {
            activate(config.position);
        }
        locate.addEventListener('click', act);
        clear.addEventListener('click', act);
    }

    // Let other footer integrations register or load Maps before handling visitor actions.
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init, { once: true });
    } else {
        init();
    }
})();

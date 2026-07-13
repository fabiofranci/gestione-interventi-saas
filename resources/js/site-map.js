import L from 'leaflet';
import markerIcon from 'leaflet/dist/images/marker-icon.png?url';
import markerIcon2x from 'leaflet/dist/images/marker-icon-2x.png?url';
import markerShadow from 'leaflet/dist/images/marker-shadow.png?url';

L.Icon.Default.mergeOptions({ iconUrl: markerIcon, iconRetinaUrl: markerIcon2x, shadowUrl: markerShadow });

const escapeHtml = value => { const node = document.createElement('div'); node.textContent = String(value ?? ''); return node.innerHTML; };

function initializeSiteMaps() {
    document.querySelectorAll('[data-site-map]:not([data-ready])').forEach(root => {
        root.dataset.ready = '1';
        const hasCoordinates = root.dataset.latitude !== '' && root.dataset.longitude !== '';
        const initialLat = hasCoordinates ? Number(root.dataset.latitude) : 43.843;
        const initialLon = hasCoordinates ? Number(root.dataset.longitude) : 10.5079;
        const radius = Number(root.dataset.radius || 150);
        let selected = { latitude: initialLat, longitude: initialLon, source: 'map_marker', display_name: root.dataset.displayName || '', address: {} };
        let syncingFields = false;
        const map = L.map(root.querySelector('[data-map]')).setView([initialLat, initialLon], hasCoordinates ? 17 : 11);
        L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors' }).addTo(map);
        const marker = L.marker([initialLat, initialLon], { draggable: true }).addTo(map);
        const circle = L.circle([initialLat, initialLon], { radius, color: '#0f766e', fillOpacity: 0.12 }).addTo(map);
        const status = root.querySelector('[data-status]'); const results = root.querySelector('[data-results]');
        const csrf = document.querySelector('meta[name="csrf-token"]').content;
        const statePath = root.dataset.statePath || 'data';
        const paths = {
            latitude: `${statePath}.latitude`,
            longitude: `${statePath}.longitude`,
            source: `${statePath}.coordinates_source`,
        };
        const livewireHost = root.closest('[wire\\:id]');
        const wire = livewireHost && window.Livewire
            ? window.Livewire.find(livewireHost.getAttribute('wire:id'))
            : null;
        const findInput = path => Array.from((livewireHost || document).querySelectorAll('input')).find(input => Array.from(input.attributes).some(attribute => attribute.name.startsWith('wire:model') && attribute.value === path));
        const updateInput = (path, value) => {
            const input = findInput(path);

            if (!input || input.value === value) {
                return;
            }

            input.value = value;
            input.dispatchEvent(new Event('input', { bubbles: true }));
            input.dispatchEvent(new Event('change', { bubbles: true }));
        };
        const syncFormState = (lat, lon, source) => {
            const latitude = Number(lat).toFixed(7);
            const longitude = Number(lon).toFixed(7);

            syncingFields = true;
            wire?.$set(paths.latitude, latitude, false);
            wire?.$set(paths.longitude, longitude, false);
            wire?.$set(paths.source, source, false);
            updateInput(paths.latitude, latitude);
            updateInput(paths.longitude, longitude);
            syncingFields = false;
        };
        const setPosition = (lat, lon, source = 'map_marker', sync = true) => {
            selected = { ...selected, latitude: lat, longitude: lon, source };
            marker.setLatLng([lat, lon]);
            circle.setLatLng([lat, lon]);
            map.panTo([lat, lon]);
            root.querySelector('[data-coordinates]').textContent = `${lat.toFixed(7)}, ${lon.toFixed(7)}`;

            if (sync) {
                syncFormState(lat, lon, source);
            }
        };
        const syncManualCoordinates = () => {
            if (syncingFields) {
                return;
            }

            const latitudeInput = findInput(paths.latitude);
            const longitudeInput = findInput(paths.longitude);

            if (!latitudeInput?.value.trim() || !longitudeInput?.value.trim()) {
                return;
            }

            const latitude = Number(latitudeInput.value);
            const longitude = Number(longitudeInput.value);

            if (!Number.isFinite(latitude) || !Number.isFinite(longitude) || latitude < -90 || latitude > 90 || longitude < -180 || longitude > 180) {
                return;
            }

            setPosition(latitude, longitude, 'manual');
        };

        findInput(paths.latitude)?.addEventListener('change', syncManualCoordinates);
        findInput(paths.longitude)?.addEventListener('change', syncManualCoordinates);
        marker.on('dragend', event => setPosition(event.target.getLatLng().lat, event.target.getLatLng().lng)); map.on('click', event => setPosition(event.latlng.lat, event.latlng.lng));
        async function post(url, data = {}) { const response = await fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf }, body: JSON.stringify(data) }); const json = await response.json(); if (!response.ok) throw new Error(json.message || 'Operazione non riuscita.'); return json; }
        root.querySelector('[data-search]').addEventListener('click', async () => { status.textContent = 'Ricerca indirizzo…'; results.innerHTML = ''; try { const data = await post(root.dataset.searchUrl); status.textContent = data.results.length ? 'Scegli una delle posizioni trovate.' : 'Nessun risultato.'; data.results.forEach(item => { const button = document.createElement('button'); button.type = 'button'; button.className = 'site-map-result'; button.innerHTML = `<strong>${escapeHtml(item.display_name)}</strong><small>${item.latitude.toFixed(7)}, ${item.longitude.toFixed(7)} · ${escapeHtml(item.osm_type)}</small>`; button.addEventListener('click', () => { selected = { ...item, source: 'address_geocoding' }; setPosition(item.latitude, item.longitude, 'address_geocoding'); status.textContent = 'Posizione selezionata: premi Salva posizione.'; }); results.appendChild(button); }); } catch (error) { status.textContent = error.message; } });
        root.querySelector('[data-current]').addEventListener('click', () => { if (!navigator.geolocation) { status.textContent = 'Geolocalizzazione non supportata.'; return; } status.textContent = 'Acquisizione posizione…'; navigator.geolocation.getCurrentPosition(position => { setPosition(position.coords.latitude, position.coords.longitude, 'device_location'); status.textContent = `Posizione acquisita, precisione ${Math.round(position.coords.accuracy)} m. Conferma prima di salvare.`; }, error => { status.textContent = error.code === 1 ? 'Permesso posizione negato.' : 'Posizione non disponibile.'; }, { enableHighAccuracy: true, timeout: 10000, maximumAge: 0 }); });
        root.querySelector('[data-reverse]').addEventListener('click', async () => { status.textContent = 'Rilevamento indirizzo…'; try { const data = await post(root.dataset.reverseUrl, selected); if (!data.result) throw new Error('Indirizzo non rilevato.'); selected.display_name = data.result.display_name; selected.address = data.result.address; root.querySelector('[data-detected]').textContent = data.result.display_name; root.querySelector('[data-use-address]').hidden = false; status.textContent = 'Indirizzo rilevato. I campi amministrativi non sono stati modificati.'; } catch (error) { status.textContent = error.message; } });
        async function save(useAddress = false, verify = false) { status.textContent = 'Salvataggio posizione…'; try { await post(root.dataset.updateUrl, { ...selected, use_detected_address: useAddress, address_components: selected.address, verify }); status.textContent = 'Posizione salvata. Ricarico la scheda…'; location.reload(); } catch (error) { status.textContent = error.message; } }
        root.querySelector('[data-save]').addEventListener('click', () => save(false, false)); root.querySelector('[data-verify]').addEventListener('click', () => save(false, true)); root.querySelector('[data-use-address]').addEventListener('click', () => save(true, false));
    });
}

document.addEventListener('DOMContentLoaded', initializeSiteMaps); document.addEventListener('livewire:navigated', initializeSiteMaps); document.addEventListener('livewire:initialized', initializeSiteMaps);

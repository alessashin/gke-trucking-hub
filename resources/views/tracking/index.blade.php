@extends('layouts.admin')

@section('title', 'Live Cargo Tracking')
@section('page_title', 'Live Cargo & Fleet GPS Telemetry')

@section('content')
<div class="space-y-6" x-data="liveTrackingApp()" x-init="init()">

    <!-- Search & Focus Toolbar -->
    <div class="p-4 bg-white rounded-xl shadow-xs border border-slate-200/80 flex flex-col md:flex-row md:items-center justify-between gap-3 text-xs">
        <div class="flex items-center gap-2 flex-1 max-w-md">
            <div class="relative flex-1">
                <i data-lucide="search" class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2"></i>
                <input type="text" x-model="searchQuery" @keydown.enter="focusMatching()" placeholder="Search truck code (TRK-001), plate, driver..."
                       class="w-full pl-9 pr-3 py-2 bg-slate-50 border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-royal-500">
            </div>
            <button @click="focusMatching()" class="px-4 py-2 bg-royal-600 hover:bg-royal-700 text-white font-bold rounded-lg">Locate</button>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <select x-model="selectedRegion" @change="renderVehicleMarkers(); fitAllVehicles()"
                    class="px-3 py-1.5 bg-slate-50 border border-slate-200 rounded-lg font-semibold text-slate-700">
                <option value="" x-text="'All Regions (' + regions.length + ')'">All Regions</option>
                <template x-for="reg in regions" :key="reg">
                    <option :value="reg" x-text="reg"></option>
                </template>
            </select>
            <span class="px-2.5 py-1 rounded-lg bg-emerald-100 text-emerald-800 font-bold text-[10px]">● Fleet Last-Known Positions</span>
            <button @click="selectedRegion = ''; renderVehicleMarkers(); fitAllVehicles()" class="px-3 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold rounded-lg">Show All Fleet</button>
            <a href="/vehicles" class="px-3 py-1.5 bg-royal-50 hover:bg-royal-100 text-royal-800 font-bold rounded-lg">Fleet Vehicles &rarr;</a>
        </div>
    </div>

    <div x-show="regionsLoaded && regions.length === 0" x-cloak
         class="p-3.5 bg-blue-50/70 border border-dashed border-royal-300 rounded-xl text-xs font-semibold text-royal-900">
        No regions loaded yet &mdash; Upload this contract's Excel file to populate its regions and schools.
    </div>

    <!-- Active Vehicles Map + Sidebar -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
        <!-- Main OSM Map (8 Cols) -->
        <div class="lg:col-span-8 bg-white rounded-xl shadow-xs border border-slate-200/80 overflow-hidden flex flex-col">
            <div class="px-5 py-3 bg-slate-50 border-b border-slate-200 flex items-center justify-between text-xs">
                <div class="flex items-center gap-2 font-bold text-slate-800">
                    <i data-lucide="map" class="w-4 h-4 text-royal-600"></i>
                    <span x-text="focusedVehicle ? ('Tracking: ' + focusedVehicle.truck_code + ' • ' + focusedVehicle.plate_number) : 'All Active GKE Vehicles & DepEd Route Stops'"></span>
                </div>
                <div class="flex items-center gap-2 text-[10px] font-bold">
                    <span class="flex items-center gap-1"><span class="w-2.5 h-2.5 rounded-full inline-block" style="background:#16a34a"></span>Done</span>
                    <span class="flex items-center gap-1"><span class="w-2.5 h-2.5 rounded-full inline-block" style="background:#2563eb"></span>In-Transit</span>
                    <span class="flex items-center gap-1"><span class="w-2.5 h-2.5 rounded-full inline-block" style="background:#d97706"></span>Pending</span>
                    <span class="flex items-center gap-1"><span class="w-2.5 h-2.5 rounded-full inline-block" style="background:#dc2626"></span>Delayed</span>
                </div>
            </div>
            <div id="liveTrackingMap" class="w-full h-[500px] bg-slate-100 z-10"></div>
        </div>

        <!-- Fleet Real-Time Cards (4 Cols) -->
        <div class="lg:col-span-4 bg-white rounded-xl shadow-xs border border-slate-200/80 p-4 flex flex-col">
            <div class="flex items-center justify-between pb-3 mb-3 border-b border-slate-100">
                <div class="flex items-center gap-2 font-bold text-xs text-slate-800">
                    <i data-lucide="truck" class="w-4 h-4 text-royal-600"></i>
                    <span>Live Fleet Roster (<span x-text="filteredVehicles.length"></span>)</span>
                </div>
                <span class="px-1.5 py-0.5 text-[10px] font-bold text-emerald-700 bg-emerald-100 rounded">● Synced</span>
            </div>

            <div class="space-y-2.5 text-xs max-h-[450px] overflow-y-auto pr-1">
                <template x-for="v in filteredVehicles" :key="v.id">
                    <div @click="focusVehicle(v)"
                         class="p-3 rounded-xl border-2 cursor-pointer transition"
                         :class="focusedVehicle && focusedVehicle.id === v.id
                             ? 'bg-blue-50 border-royal-600 shadow-xs'
                             : 'bg-slate-50 border-slate-200 hover:border-royal-300'">
                        <div class="flex items-center justify-between font-bold text-slate-900">
                            <span x-text="v.truck_code + ' • ' + v.plate_number"></span>
                            <span class="text-[10px] px-1.5 py-0.5 rounded font-bold text-white"
                                  :style="'background:' + vehicleHex(v.status)"
                                  x-text="v.status"></span>
                        </div>
                        <p class="text-[11px] text-slate-600 mt-1">
                            Driver: <strong x-text="v.assigned_driver_name || 'Unassigned'"></strong> &bull;
                            <span class="font-mono" x-text="(v.speed_kmh || 0) + ' km/h'"></span>
                        </p>
                        <p class="text-[11px] text-royal-700 font-semibold mt-0.5" x-text="v.current_location || 'Cebu Hub'"></p>
                        <div class="mt-2 flex items-center gap-2 text-[10px]">
                            <a :href="'/maintenance?vehicle=' + v.id" @click.stop class="text-amber-700 hover:underline font-bold">Maintenance</a>
                            <span class="text-slate-300">&bull;</span>
                            <a x-show="v.assigned_driver_id" :href="'/drivers/' + v.assigned_driver_id + '/shipments'" @click.stop class="text-royal-700 hover:underline font-bold">Driver Manifest &rarr;</a>
                        </div>
                    </div>
                </template>
            </div>
        </div>
    </div>

</div>

<script>
function liveTrackingApp() {
    return {
        vehicles: [],
        regions: [],
        regionsLoaded: false,
        selectedRegion: '',
        focusedVehicle: null,
        searchQuery: '',
        map: null,
        markersById: {},

        get filteredVehicles() {
            if (!this.selectedRegion) return this.vehicles;
            const target = this.selectedRegion.toLowerCase();
            return this.vehicles.filter(v => {
                const drvReg = String(v.driver_region || '').toLowerCase();
                const loc = String(v.current_location || '').toLowerCase();
                return drvReg === target || loc.includes(target);
            });
        },

        vehicleHex(st) {
            if (st === 'Active') return '#16a34a';
            if (st === 'Needs Attention' || st === 'In Maintenance') return '#dc2626';
            return '#d97706';
        },

        async init() {
            this.map = L.map('liveTrackingMap').setView([9.2, 124.3], 6);
            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                attribution: '&copy; OpenStreetMap contributors | GKE GPS Telemetry',
                maxZoom: 19
            }).addTo(this.map);

            const [regRes, res] = await Promise.all([
                fetch('/api/v1/regions'),
                fetch('/api/v1/vehicles')
            ]);
            if (regRes.ok) {
                const rData = await regRes.json();
                this.regions = rData.regions || [];
            }
            this.regionsLoaded = true;

            if (res.ok) {
                const data = await res.json();
                this.vehicles = data.vehicles || [];
                this.renderVehicleMarkers();

                const urlP = new URLSearchParams(window.location.search);
                const vParam = urlP.get('vehicle');
                if (vParam) {
                    const match = this.vehicles.find(v =>
                        String(v.id) === vParam || v.truck_code.toLowerCase() === vParam.toLowerCase()
                    );
                    if (match) {
                        this.focusVehicle(match);
                    } else {
                        this.fitAllVehicles();
                    }
                } else {
                    this.fitAllVehicles();
                }
            }
            this.$nextTick(() => lucide.createIcons());
        },

        renderVehicleMarkers() {
            Object.values(this.markersById).forEach(m => this.map.removeLayer(m));
            this.markersById = {};
            this.filteredVehicles.forEach(v => {
                const lat = Number(v.current_lat || 10.3157);
                const lng = Number(v.current_lng || 123.8854);
                const bg = this.vehicleHex(v.status);
                const icon = L.divIcon({
                    className: 'trk-pin',
                    html: `<div style="background:${bg};color:white;padding:4px 9px;border-radius:8px;font-weight:900;font-size:10px;border:2px solid white;box-shadow:0 3px 8px rgba(0,0,0,0.4);white-space:nowrap;">🚚 ${v.truck_code}</div>`,
                    iconSize: [90, 24],
                    iconAnchor: [45, 12]
                });
                const m = L.marker([lat, lng], { icon }).addTo(this.map)
                    .bindPopup(`<b>${v.truck_code} • ${v.plate_number}</b><br>${v.truck_model} (${v.vehicle_type})<br>Driver: <b>${v.assigned_driver_name || 'Unassigned'}</b><br>Status: ${v.status} (${v.speed_kmh || 0} km/h)<br>Location: ${v.current_location || 'Hub'}`);
                this.markersById[v.id] = m;
            });
        },

        focusVehicle(v) {
            this.focusedVehicle = v;
            const lat = Number(v.current_lat || 10.3157);
            const lng = Number(v.current_lng || 123.8854);
            this.map.setView([lat, lng], 14, { animate: true });
            const m = this.markersById[v.id];
            if (m) m.openPopup();
        },

        focusMatching() {
            const q = this.searchQuery.toLowerCase().trim();
            if (!q) return this.fitAllVehicles();
            const match = this.filteredVehicles.find(v =>
                v.truck_code.toLowerCase().includes(q)
                || v.plate_number.toLowerCase().includes(q)
                || (v.assigned_driver_name || '').toLowerCase().includes(q)
            );
            if (match) this.focusVehicle(match);
        },

        fitAllVehicles() {
            this.focusedVehicle = null;
            const pts = this.filteredVehicles.map(v => [Number(v.current_lat || 10.3157), Number(v.current_lng || 123.8854)]);
            if (pts.length > 0) this.map.fitBounds(L.latLngBounds(pts), { padding: [45, 45] });
        }
    };
}
</script>
@endsection

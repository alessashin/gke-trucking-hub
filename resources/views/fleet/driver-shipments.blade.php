@extends('layouts.admin')

@section('title', 'Driver Shipments & School Manifest')
@section('page_title', 'Driver School Manifest & Route Assignment')

@section('content')
<div class="space-y-6" x-data="driverManifestApp()" x-init="init()">

    <!-- Driver Header Banner -->
    <div class="p-5 bg-gradient-to-r from-royal-950 via-royal-900 to-blue-800 text-white rounded-2xl shadow-lg flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div>
            <div class="flex flex-wrap items-center gap-2 text-xs">
                <a href="/drivers" class="text-blue-200 hover:text-white font-bold">&larr; All Drivers</a>
                <span class="text-blue-400">&bull;</span>
                <span class="px-2 py-0.5 rounded-full bg-white/15 font-bold text-[10px]" x-text="driver.assigned_region || 'All Regions'"></span>
                <span class="px-2 py-0.5 rounded-full bg-emerald-500/25 border border-emerald-400/40 text-emerald-200 font-bold text-[10px]" x-text="driver.truck_plate || 'Unassigned Truck'"></span>
            </div>
            <h1 class="text-2xl font-black mt-1.5"
                x-text="activeShipment
                    ? (activeShipment.tracking_number + ' — Shipment Manifest (' + (driver.name || 'Field Driver') + ')')
                    : ((driver.name || 'Field Driver') + ' — Assigned School Manifest')"></h1>
            <p class="text-xs text-blue-100/90 mt-0.5">
                <template x-if="activeShipment">
                    <span>Batch: <span class="font-mono font-bold text-white" x-text="activeShipment.batch_number"></span> &bull; </span>
                </template>
                License: <span class="font-mono font-bold" x-text="driver.license_no || 'N/A'"></span> &bull;
                Phone: <span class="font-mono font-bold" x-text="driver.phone || '—'"></span> &bull;
                Total Cartons: <strong class="text-amber-300" x-text="totalCartons.toLocaleString() + ' ctns'"></strong>
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <button type="button" @click="openAssignModal()"
                    class="px-4 py-2.5 bg-emerald-500 hover:bg-emerald-400 text-slate-950 font-black text-xs rounded-xl shadow-md flex items-center gap-1.5 transition">
                <i data-lucide="plus-circle" class="w-4 h-4"></i>
                <span x-text="activeShipment ? ('+ Add Schools to ' + activeShipment.tracking_number) : '+ Assign Schools to Driver'"></span>
            </button>
            <a :href="'/shipments?driver_id=' + driverId"
               class="px-3.5 py-2.5 bg-white/10 hover:bg-white/20 border border-white/20 text-white font-bold text-xs rounded-xl transition">
                View Shipments Table
            </a>
        </div>
    </div>

    <!-- Shipment Scope Switcher Bar (Shows active shipment context & lets dispatcher switch shipments or view all driver stops) -->
    <div x-show="shipments.length > 0 || activeShipment" x-cloak
         class="bg-white rounded-xl border border-royal-200 bg-royal-50/40 px-4 py-3 flex flex-wrap items-center justify-between gap-3 text-xs">
        <div class="flex flex-wrap items-center gap-2">
            <span class="px-2 py-0.5 rounded-full text-[10px] font-black uppercase"
                  :class="activeShipment ? 'bg-royal-700 text-white' : 'bg-slate-700 text-white'"
                  x-text="activeShipment ? ('Shipment Scope: ' + activeShipment.tracking_number) : 'Scope: All Driver Route Stops'"></span>
            <span x-show="activeShipment" class="text-slate-600 font-semibold"
                  x-text="(activeShipment?.region || 'All Regions') + ' • ' + stops.length + ' School(s) • ' + totalCartons.toLocaleString() + ' ctns'"></span>
        </div>
        <div class="flex flex-wrap items-center gap-1.5">
            <button type="button" @click="selectShipmentScope('')"
                    class="px-2.5 py-1 rounded-lg font-bold text-[11px] border transition"
                    :class="!activeShipmentId ? 'bg-slate-800 text-white border-slate-800' : 'bg-white text-slate-700 border-slate-300 hover:bg-slate-100'">
                All Driver Stops
            </button>
            <template x-for="sh in shipments" :key="sh.id">
                <button type="button" @click="selectShipmentScope(String(sh.id))"
                        class="px-2.5 py-1 rounded-lg font-mono font-bold text-[11px] border transition"
                        :class="String(activeShipmentId) === String(sh.id)
                            ? 'bg-royal-700 text-white border-royal-700 shadow-xs'
                            : 'bg-white text-royal-800 border-royal-200 hover:bg-royal-50'"
                        x-text="sh.tracking_number + ' (' + (sh.school_count || 0) + ' sch • ' + (sh.total_cartons || 0) + ' ctns)'"></button>
            </template>
        </div>
    </div>

    <div x-show="toast" x-cloak class="p-3 bg-emerald-50 border border-emerald-300 text-emerald-900 rounded-xl text-xs font-bold flex items-center justify-between">
        <span x-text="toast"></span>
        <button type="button" @click="toast = ''">&times;</button>
    </div>

    <div x-show="driverNotFound" x-cloak class="p-4 bg-rose-50 border border-rose-300 text-rose-900 rounded-xl text-xs font-bold flex items-center justify-between">
        <span>This driver account no longer exists or has been removed.</span>
        <a href="/drivers" class="px-3 py-1.5 bg-rose-600 hover:bg-rose-700 text-white rounded-lg font-bold">&larr; Back to Drivers</a>
    </div>

    <!-- Status Color Legend & Summary Strip -->
    <div class="bg-white rounded-xl border border-slate-200 p-3.5 flex flex-wrap items-center justify-between gap-3 text-xs">
        <div class="flex flex-wrap items-center gap-4 font-bold">
            <span class="text-[11px] uppercase tracking-wider text-slate-400">Pin &amp; Stop Color Code:</span>
            <span class="flex items-center gap-1.5"><span class="w-3.5 h-3.5 rounded-full inline-block" style="background:#16a34a"></span> Done / Completed (<span x-text="countByColor('green')"></span>)</span>
            <span class="flex items-center gap-1.5"><span class="w-3.5 h-3.5 rounded-full inline-block" style="background:#2563eb"></span> In-Transit (<span x-text="countByColor('blue')"></span>)</span>
            <span class="flex items-center gap-1.5"><span class="w-3.5 h-3.5 rounded-full inline-block" style="background:#d97706"></span> Pending (<span x-text="countByColor('amber')"></span>)</span>
            <span class="flex items-center gap-1.5"><span class="w-3.5 h-3.5 rounded-full inline-block" style="background:#dc2626"></span> Delayed / Rejected (<span x-text="countByColor('red')"></span>)</span>
        </div>
        <span class="text-xs font-mono font-bold text-royal-700" x-text="'OSRM Distance: ' + routeDistanceKm + ' km'"></span>
    </div>

    <!-- Main 2-Column Layout: Manifest Table + Status-Coded OSRM Map -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
        <!-- Assigned Schools Manifest (7 Cols) -->
        <div class="lg:col-span-7 bg-white rounded-xl border border-slate-200/90 shadow-xs overflow-hidden flex flex-col">
            <div class="px-5 py-3.5 bg-slate-50 border-b border-slate-200 flex items-center justify-between">
                <h3 class="text-xs font-black uppercase tracking-wider text-slate-700">
                    <span x-text="activeShipment ? ('Shipment ' + activeShipment.tracking_number + ' Schools') : 'Assigned DepEd Schools'"></span>
                    (<span x-text="stops.length"></span>)
                </h3>
                <span class="text-[11px] text-slate-500">Status &amp; stops sync live to Shipments, Driver PWA &amp; Map</span>
            </div>

            <div class="divide-y divide-slate-100 max-h-[540px] overflow-y-auto">
                <template x-if="stops.length === 0">
                    <div class="p-10 text-center text-xs text-slate-400 space-y-2">
                        <p class="font-bold text-slate-600">No schools assigned to this driver yet.</p>
                        <button @click="openAssignModal()" class="px-4 py-2 bg-royal-600 text-white rounded-lg font-bold">+ Assign Schools Now</button>
                    </div>
                </template>

                <template x-for="(stop, idx) in stops" :key="String(stop.school_db_id || stop.id || stop.school_id)">
                    <div class="p-4 hover:bg-slate-50/90 transition flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                        <div class="flex items-start gap-3 min-w-0">
                            <!-- Status Color-Coded Stop Number Badge -->
                            <div class="w-8 h-8 rounded-full text-white font-black text-xs flex items-center justify-center flex-shrink-0 shadow-sm border-2 border-white ring-2 ring-slate-200"
                                 :style="'background:' + statusHex(stop.stop_status || stop.delivery_status)"
                                 x-text="idx + 1"></div>

                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <span x-show="stop.project_code" class="px-1.5 py-0.5 rounded font-black text-[10px] uppercase bg-indigo-100 text-indigo-800 border border-indigo-200" x-text="stop.project_code"></span>
                                    <span class="px-1.5 py-0.5 bg-royal-100 text-royal-800 rounded font-mono font-bold text-[10px]" x-text="'ID: ' + stop.school_id"></span>
                                    <span class="text-xs font-black text-slate-900" x-text="stop.school_name"></span>
                                </div>
                                <p class="text-[11px] text-slate-500 mt-0.5" x-text="stop.municipality + ', ' + stop.division + ' • ' + stop.region"></p>
                                <div class="mt-1.5 flex flex-wrap items-center gap-1.5 text-[10px]">
                                    <span class="px-2 py-0.5 bg-amber-50 border border-amber-200 text-amber-900 rounded font-bold" x-text="stop.assigned_lots_label || stop.lot_no || 'NO LOTS ASSIGNED'"></span>
                                    <template x-for="[lKey, lQty] in Object.entries(stop.lot_allocations || {})" :key="lKey">
                                        <span class="px-1.5 py-0.5 bg-blue-50 text-royal-800 border border-blue-200 rounded font-mono font-bold text-[9px]"
                                              x-text="lKey + ': ' + lQty"></span>
                                    </template>
                                    <span class="font-mono font-semibold text-slate-600" x-text="'(' + (stop.total_cartons || 0) + ' ctns)'"></span>
                                    <template x-if="getStopWeather(stop)">
                                        <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded border font-bold"
                                              :class="getStopWeather(stop).advisory?.active
                                                  ? 'bg-rose-50 border-rose-300 text-rose-800'
                                                  : 'bg-sky-50 border-sky-200 text-sky-900'">
                                            <span x-text="getStopWeather(stop).current?.icon || '🌤️'"></span>
                                            <span x-text="(getStopWeather(stop).current?.temperature_c ?? '--') + '°C • ' + (getStopWeather(stop).current?.rain_probability ?? 0) + '% rain'"></span>
                                            <span x-show="getStopWeather(stop).advisory?.active" class="text-rose-700 font-black" x-text="'⚠ ' + (getStopWeather(stop).advisory?.title || 'Storm')"></span>
                                        </span>
                                    </template>
                                </div>
                            </div>
                        </div>

                        <div class="flex items-center gap-1.5 flex-shrink-0">
                            <select :value="normalizeStatus(stop.stop_status || stop.delivery_status)"
                                    @change="updateStopStatus(stop, $event.target.value)"
                                    class="px-2 py-1 rounded-lg text-[11px] font-bold text-white border-0 shadow-xs cursor-pointer"
                                    :style="'background:' + statusHex(stop.stop_status || stop.delivery_status)">
                                <option value="Done" class="bg-white text-slate-900">Done</option>
                                <option value="In-Transit" class="bg-white text-slate-900">In-Transit</option>
                                <option value="Pending" class="bg-white text-slate-900">Pending</option>
                                <option value="Delayed" class="bg-white text-slate-900">Delayed</option>
                                <option value="Rejected" class="bg-white text-slate-900">Rejected</option>
                            </select>

                            <a :href="'/reports/pdf-collage/' + encodeURIComponent(stop.school_id)" target="_blank"
                               class="p-1.5 bg-slate-100 hover:bg-royal-100 text-slate-700 hover:text-royal-800 rounded-lg" title="2-Page PDF Collage">
                                <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7Z"/><path d="M14 2v4a2 2 0 0 0 2 2h4"/><path d="M10 9H8"/><path d="M16 13H8"/><path d="M16 17H8"/></svg>
                            </a>
                            <button type="button" @click="removeStop(stop)" class="p-1.5 bg-rose-50 hover:bg-rose-100 text-rose-700 rounded-lg" title="Remove school from route">
                                <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/><path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/><line x1="10" x2="10" y1="11" y2="17"/><line x1="14" x2="14" y1="11" y2="17"/></svg>
                            </button>
                        </div>
                    </div>
                </template>
            </div>
        </div>

        <!-- Status Color-Coded OSRM Route Map (5 Cols) -->
        <div class="lg:col-span-5 bg-white rounded-xl border border-slate-200/90 shadow-xs overflow-hidden flex flex-col">
            <div class="px-5 py-3.5 bg-slate-50 border-b border-slate-200 flex items-center justify-between">
                <span class="text-xs font-black uppercase tracking-wider text-slate-700">Live Status Route Map (OSRM)</span>
                <span class="text-[10px] font-bold px-2 py-0.5 rounded bg-emerald-100 text-emerald-800" x-text="routingMode === 'osrm' ? 'Road-Snapped' : 'Offline Line'"></span>
            </div>
            <div id="driverManifestMap" class="w-full h-[540px] bg-slate-100 z-10"></div>
        </div>
    </div>

    <!-- MODAL: + ASSIGN SCHOOLS TO DRIVER (Multi-Select Search by School ID / Name / Region / Division) -->
    <div x-show="assignModalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/55 backdrop-blur-xs">
        <div class="w-full max-w-3xl bg-white rounded-2xl shadow-2xl border border-slate-200 overflow-hidden max-h-[88vh] flex flex-col">
            <div class="px-6 py-4 bg-royal-sidebar text-white flex items-center justify-between">
                <div>
                    <h3 class="text-sm font-bold" x-text="'+ Assign DepEd Schools to ' + (driver.name || 'Driver')"></h3>
                    <p class="text-[11px] text-blue-200">Search by 6-Digit School ID or School Name, filter by Region/Division, and select multiple schools.</p>
                </div>
                <button @click="assignModalOpen = false" class="text-blue-200 hover:text-white text-lg">&times;</button>
            </div>

            <!-- Filter Inputs -->
            <div class="p-4 bg-slate-50 border-b border-slate-200 grid grid-cols-1 sm:grid-cols-12 gap-2 text-xs">
                <div class="sm:col-span-5">
                    <input type="text" x-model="schoolSearch" @input.debounce.250ms="searchSchools()"
                           placeholder="Search School ID (e.g. 130774) or Name..."
                           class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-royal-500">
                </div>
                <div class="sm:col-span-3">
                    <select x-model="assignRegion" :disabled="isRegionLocked" @change="assignDivision = ''; loadDivisions(); searchSchools()"
                            class="w-full px-2.5 py-2 bg-white border border-slate-300 rounded-lg font-semibold">
                        <option value="All Regions">All Regions</option>
                        <template x-for="reg in regions" :key="reg">
                            <option :value="reg" x-text="reg"></option>
                        </template>
                    </select>
                </div>
                <div class="sm:col-span-4">
                    <select x-model="assignDivision" @change="searchSchools()"
                            class="w-full px-2.5 py-2 bg-white border border-slate-300 rounded-lg font-semibold">
                        <option value="">All Divisions</option>
                        <template x-for="dv in divisionOptions" :key="dv">
                            <option :value="dv" x-text="dv"></option>
                        </template>
                    </select>
                </div>
            </div>

            <!-- Results List with Multi-Select Checkboxes -->
            <div class="flex-1 overflow-y-auto divide-y divide-slate-100">
                <template x-for="s in candidateSchools" :key="s.id">
                    <label class="p-3 flex items-center justify-between gap-3 hover:bg-blue-50/50 cursor-pointer text-xs">
                        <div class="flex items-center gap-3 min-w-0">
                            <input type="checkbox" :value="s.id" x-model="selectedSchoolIds"
                                   class="w-4 h-4 rounded text-royal-600 border-slate-300">
                            <div class="min-w-0">
                                <div class="font-bold text-slate-900 truncate">
                                    <span class="font-mono text-royal-700 mr-1" x-text="s.school_id"></span>
                                    <span x-text="s.school_name"></span>
                                </div>
                                <div class="text-[11px] text-slate-500" x-text="s.municipality + ', ' + s.division + ' (' + s.region + ')'"></div>
                            </div>
                        </div>
                        <div class="text-right flex-shrink-0">
                            <span class="px-2 py-0.5 bg-amber-50 text-amber-800 border border-amber-200 rounded font-bold text-[10px]" x-text="s.assigned_lots_label || s.lot_no || '—'"></span>
                            <div class="text-[10px] font-mono text-slate-500 mt-0.5" x-text="Number(s.total_cartons || 0) + ' ctns'"></div>
                        </div>
                    </label>
                </template>
            </div>

            <div class="p-4 bg-slate-50 border-t border-slate-200 flex items-center justify-between text-xs">
                <span class="font-bold text-royal-800" x-text="selectedSchoolIds.length + ' school(s) selected'"></span>
                <div class="flex gap-2">
                    <button type="button" @click="assignModalOpen = false" class="px-4 py-2 bg-white border border-slate-300 rounded-lg font-bold text-slate-700">Cancel</button>
                    <button type="button" @click="commitAssignSchools()" :disabled="selectedSchoolIds.length === 0 || assigning"
                            class="px-5 py-2 bg-royal-600 hover:bg-royal-700 text-white rounded-lg font-bold shadow-xs disabled:opacity-40">
                        <span x-text="assigning ? 'Assigning...' : 'Assign Selected Schools to Driver'"></span>
                    </button>
                </div>
            </div>
        </div>
    </div>

</div>

<script>
function driverManifestApp() {
    return {
        authUser: window.__GKE_USER__ || null,
        driverId: Number('{{ $driverId ?? 5 }}'),
        activeShipmentId: new URLSearchParams(window.location.search).get('shipment_id') || '',
        activeShipment: null,
        shipments: [],
        driver: {},
        stops: [],
        routeDistanceKm: '0.0',
        routingMode: 'osrm',
        toast: '',
        driverNotFound: false,

        // Assign Schools modal state
        assignModalOpen: false,
        schoolSearch: '',
        regions: [],
        assignRegion: 'All Regions',
        assignDivision: '',
        isRegionLocked: false,
        divisionOptions: [],
        candidateSchools: [],
        selectedSchoolIds: [],
        assigning: false,

        map: null,
        routeLayer: null,
        weatherByCoord: {},

        get totalCartons() {
            return this.stops.reduce((sum, s) => sum + Number(s.total_cartons || 0), 0);
        },

        coordWeatherKey(lat, lng) {
            const la = Number(lat), ln = Number(lng);
            if (!Number.isFinite(la) || !Number.isFinite(ln)) return '';
            return `${la.toFixed(2)},${ln.toFixed(2)}`;
        },
        getStopWeather(stop) {
            if (!stop) return null;
            const k = this.coordWeatherKey(stop.latitude, stop.longitude);
            return k ? (this.weatherByCoord[k] || null) : null;
        },
        async fetchWeatherForStops() {
            const unique = new Map();
            for (const s of this.stops) {
                const k = this.coordWeatherKey(s.latitude, s.longitude);
                if (k && !this.weatherByCoord[k] && !unique.has(k)) {
                    unique.set(k, { lat: Number(s.latitude), lng: Number(s.longitude) });
                }
            }
            await Promise.all([...unique.values()].map(async (c) => {
                try {
                    const r = await fetch(`/api/v1/weather?lat=${encodeURIComponent(c.lat)}&lng=${encodeURIComponent(c.lng)}`);
                    if (r.ok) {
                        const d = await r.json();
                        this.weatherByCoord = { ...this.weatherByCoord, [this.coordWeatherKey(c.lat, c.lng)]: d };
                    }
                } catch (_) {}
            }));
        },

        normalizeStatus(st) {
            const s = String(st || 'Pending').toLowerCase();
            if (s === 'done' || s === 'delivered' || s === 'completed') return 'Done';
            if (s === 'in-transit' || s === 'en route') return 'In-Transit';
            if (s === 'delayed') return 'Delayed';
            if (s === 'rejected') return 'Rejected';
            return 'Pending';
        },
        statusHex(st) {
            const norm = this.normalizeStatus(st);
            if (norm === 'Done') return '#16a34a';
            if (norm === 'In-Transit') return '#2563eb';
            if (norm === 'Delayed' || norm === 'Rejected') return '#dc2626';
            return '#d97706';
        },
        countByColor(color) {
            return this.stops.filter(s => {
                const hex = this.statusHex(s.stop_status || s.delivery_status);
                if (color === 'green') return hex === '#16a34a';
                if (color === 'blue') return hex === '#2563eb';
                if (color === 'red') return hex === '#dc2626';
                return hex === '#d97706';
            }).length;
        },

        async init() {
            if (this.authUser && this.authUser.role === 'Region Coordinator' && this.authUser.assigned_region && this.authUser.assigned_region !== 'All Regions') {
                this.isRegionLocked = true;
                this.assignRegion = this.authUser.assigned_region;
            }
            this.map = L.map('driverManifestMap').setView([8.5, 124.2], 7);
            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                attribution: '&copy; OpenStreetMap contributors | GKE OSRM',
                maxZoom: 19
            }).addTo(this.map);
            this.routeLayer = L.layerGroup().addTo(this.map);

            await Promise.all([this.loadRegions(), this.loadManifest()]);
            if (!this.isRegionLocked && this.driver.assigned_region && this.driver.assigned_region !== 'All Regions' && this.regions.includes(this.driver.assigned_region)) {
                this.assignRegion = this.driver.assigned_region;
            }
            this.$nextTick(() => lucide.createIcons());
        },
        async loadRegions() {
            const res = await fetch('/api/v1/regions');
            if (res.ok) this.regions = (await res.json()).regions || [];
        },

        async selectShipmentScope(shipId) {
            this.activeShipmentId = shipId || '';
            const nextUrl = this.activeShipmentId
                ? `/drivers/${this.driverId}/shipments?shipment_id=${encodeURIComponent(this.activeShipmentId)}`
                : `/drivers/${this.driverId}/shipments`;
            try { window.history.replaceState({}, '', nextUrl); } catch (_) {}
            await this.loadManifest();
        },

        async loadManifest() {
            const qs = this.activeShipmentId ? ('?shipment_id=' + encodeURIComponent(this.activeShipmentId)) : '';
            const res = await fetch(`/api/v1/drivers/${this.driverId}/shipments${qs}`);
            if (res.status === 404) {
                this.driverNotFound = true;
                this.driver = {};
                this.activeShipment = null;
                this.shipments = [];
                this.stops = [];
                return;
            }
            if (res.ok) {
                this.driverNotFound = false;
                const data = await res.json();
                this.driver = data.driver || {};
                this.activeShipment = data.active_shipment || null;
                this.shipments = data.shipments || [];
                this.stops = data.stops || [];
                await this.renderMap();
                this.fetchWeatherForStops();
                this.$nextTick(() => lucide.createIcons());
            }
        },

        async renderMap() {
            this.routeLayer.clearLayers();
            if (this.stops.length === 0) return;

            const latlngs = [];
            this.stops.forEach((s, idx) => {
                const lat = Number(s.latitude);
                const lng = Number(s.longitude);
                const color = this.statusHex(s.stop_status || s.delivery_status);
                const stLabel = this.normalizeStatus(s.stop_status || s.delivery_status);
                latlngs.push([lat, lng]);

                const icon = L.divIcon({
                    className: 'status-pin',
                    html: `<div style="background:${color};color:white;width:30px;height:30px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-weight:900;font-size:12px;border:3px solid white;box-shadow:0 3px 8px rgba(0,0,0,0.45);">${idx + 1}</div>`,
                    iconSize: [30, 30],
                    iconAnchor: [15, 15]
                });
                L.marker([lat, lng], { icon }).addTo(this.routeLayer)
                    .bindPopup(`<b>Stop ${idx + 1}: ${s.school_name}</b><br>ID: ${s.school_id}<br>Status: <strong style="color:${color}">${stLabel}</strong><br>${s.assigned_lots_label || s.lot_no || 'Assigned Cargo'} (${Number(s.total_cartons || 0)} ctns)`);
            });

            if (latlngs.length === 1) {
                this.map.setView(latlngs[0], 13);
                this.routeDistanceKm = '0.0';
                return;
            }

            const coords = this.stops.map(s => `${Number(s.longitude)},${Number(s.latitude)}`).join(';');
            let ok = false;
            if (navigator.onLine) {
                try {
                    const r = await fetch(`https://router.project-osrm.org/route/v1/driving/${coords}?overview=full&geometries=geojson`);
                    if (r.ok) {
                        const d = await r.json();
                        if (d.code === 'Ok' && d.routes?.[0]?.geometry) {
                            L.geoJSON(d.routes[0].geometry, { style: { color: '#ffffff', weight: 8, opacity: 0.9 } }).addTo(this.routeLayer);
                            const road = L.geoJSON(d.routes[0].geometry, { style: { color: '#2563eb', weight: 4.5, opacity: 0.95 } }).addTo(this.routeLayer);
                            this.routeDistanceKm = (d.routes[0].distance / 1000).toFixed(1);
                            this.routingMode = 'osrm';
                            this.map.fitBounds(road.getBounds(), { padding: [35, 35] });
                            ok = true;
                        }
                    }
                } catch (_) {}
            }
            if (!ok) {
                this.routingMode = 'fallback';
                const line = L.polyline(latlngs, { color: '#d97706', weight: 4, dashArray: '6,6' }).addTo(this.routeLayer);
                this.map.fitBounds(line.getBounds(), { padding: [35, 35] });
            }
        },

        async updateStopStatus(stop, newStatus) {
            const res = await fetch(`/api/v1/drivers/${this.driverId}/stops/${stop.school_db_id}/status`, {
                method: 'PATCH',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    status: newStatus,
                    shipment_id: this.activeShipmentId ? Number(this.activeShipmentId) : null
                })
            });
            if (res.ok) {
                stop.stop_status = newStatus;
                stop.delivery_status = newStatus;
                await this.renderMap();
                this.toast = `Updated ${stop.school_name} (${stop.school_id}) status to ${newStatus}!`;
                setTimeout(() => this.toast = '', 3500);
            }
        },

        async removeStop(stop) {
            const scopeLabel = this.activeShipment ? `shipment ${this.activeShipment.tracking_number}` : `${this.driver.name}'s route`;
            if (!confirm(`Remove ${stop.school_name} from ${scopeLabel}?`)) return;
            const qs = this.activeShipmentId ? ('?shipment_id=' + encodeURIComponent(this.activeShipmentId)) : '';
            const res = await fetch(`/api/v1/drivers/${this.driverId}/stops/${stop.school_db_id}${qs}`, { method: 'DELETE' });
            if (res.ok) {
                await this.loadManifest();
                this.toast = `Removed ${stop.school_name} from ${scopeLabel}.`;
                setTimeout(() => this.toast = '', 3500);
            }
        },

        async openAssignModal() {
            this.selectedSchoolIds = [];
            this.assignModalOpen = true;
            await this.loadDivisions();
            await this.searchSchools();
        },
        async loadDivisions() {
            const p = new URLSearchParams();
            if (this.assignRegion && this.assignRegion !== 'All Regions') p.set('region', this.assignRegion);
            const res = await fetch('/api/v1/dashboard/analytics?' + p.toString());
            if (res.ok) {
                const data = await res.json();
                this.divisionOptions = [...new Set((data.divisions || []).map(d => d.division))].sort();
            }
        },
        async searchSchools() {
            const p = new URLSearchParams({
                q: this.schoolSearch,
                region: this.assignRegion,
                division: this.assignDivision,
                limit: 50
            });
            const res = await fetch('/api/v1/schools?' + p.toString());
            if (res.ok) {
                const data = await res.json();
                this.candidateSchools = data.schools || [];
            }
        },
        async commitAssignSchools() {
            this.assigning = true;
            try {
                const res = await fetch(`/api/v1/drivers/${this.driverId}/assign-schools`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        school_ids: this.selectedSchoolIds.map(Number),
                        shipment_id: this.activeShipmentId ? Number(this.activeShipmentId) : null
                    })
                });
                const data = await res.json();
                if (!res.ok) { window.gkeNotify?.(data.error || 'Assignment failed', 'error'); return; }
                this.assignModalOpen = false;
                await this.loadManifest();
                const scopeLabel = this.activeShipment ? `shipment ${this.activeShipment.tracking_number}` : `${this.driver.name}'s route`;
                this.toast = `Assigned ${data.added || this.selectedSchoolIds.length} school(s) to ${scopeLabel}!`;
                setTimeout(() => this.toast = '', 4500);
            } finally {
                this.assigning = false;
            }
        }
    };
}
</script>
@endsection

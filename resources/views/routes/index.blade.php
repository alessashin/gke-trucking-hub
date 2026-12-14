@extends('layouts.admin')

@section('title', 'Region Coordinator Route Planner (OSRM)')
@section('page_title', 'OSRM Road-Snapped Route Planner, School Assignment & Pin-Drop Editor')

@section('content')
<div class="space-y-5" x-data="routePlannerApp()" x-init="init()">

    <!-- Top Overview & Contract Banner -->
    <div class="p-5 bg-gradient-to-r from-royal-950 via-royal-900 to-indigo-900 text-white rounded-2xl shadow-lg border border-blue-900/60 flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div>
            <div class="flex flex-wrap items-center gap-2">
                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase tracking-wider border"
                      :class="routingMode === 'osrm'
                          ? 'bg-emerald-500/30 text-emerald-200 border-emerald-400/40'
                          : 'bg-amber-500/30 text-amber-200 border-amber-400/40'"
                      x-text="routingMode === 'osrm' ? '● OSRM Road-Snapped Routing Active' : '● Offline Straight-Line Fallback'"></span>
                <span class="text-xs text-blue-200">Philippine Highways &amp; Municipal Roads Engine</span>
            </div>
            <h1 class="text-xl font-black mt-1">Multi-Stop School Route Planner &amp; Pin-Drop Editor</h1>
            <p class="text-xs text-blue-100 mt-0.5">
                Contract: <span class="font-mono font-bold text-white" x-text="contractNo"></span> &bull;
                <span class="font-bold text-amber-300" x-text="lotNo"></span>
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <button @click="openAssignModal()"
                    class="px-3.5 py-2 bg-sky-500 hover:bg-sky-400 text-slate-950 font-black text-xs rounded-xl shadow-md transition flex items-center gap-1.5">
                <i data-lucide="school" class="w-4 h-4"></i>
                <span>+ Assign Schools to Driver</span>
            </button>
            <button @click="togglePinDropMode()"
                    class="px-3.5 py-2 font-bold text-xs rounded-xl shadow-md transition flex items-center gap-1.5 border"
                    :class="pinDropMode
                        ? 'bg-amber-400 text-slate-950 border-amber-300 animate-pulse'
                        : 'bg-white/10 hover:bg-white/20 text-white border-white/25'">
                <i data-lucide="map-pin" class="w-4 h-4"></i>
                <span x-text="pinDropMode ? 'Pin-Drop Mode ON (Click Map)' : 'Pin-Drop School Editor'"></span>
            </button>
            <button @click="dispatchRoute()" :disabled="dispatching"
                    class="px-4 py-2 bg-emerald-600 hover:bg-emerald-500 text-white font-bold text-xs rounded-xl shadow-md transition flex items-center gap-2">
                <i data-lucide="send" class="w-4 h-4"></i>
                <span x-text="dispatching ? 'Saving...' : 'Dispatch Route to Driver PWA'"></span>
            </button>
        </div>
    </div>

    <!-- Status Color Legend -->
    <div class="bg-white rounded-xl border border-slate-200 px-4 py-2.5 flex flex-wrap items-center justify-between gap-2 text-[11px] font-bold">
        <div class="flex flex-wrap items-center gap-4">
            <span class="text-slate-400 uppercase tracking-wider text-[10px]">Dynamic Pin Colors:</span>
            <span class="flex items-center gap-1.5"><span class="w-3 h-3 rounded-full inline-block" style="background:#16a34a"></span> Done / Completed</span>
            <span class="flex items-center gap-1.5"><span class="w-3 h-3 rounded-full inline-block" style="background:#2563eb"></span> In-Transit</span>
            <span class="flex items-center gap-1.5"><span class="w-3 h-3 rounded-full inline-block" style="background:#d97706"></span> Pending</span>
            <span class="flex items-center gap-1.5"><span class="w-3 h-3 rounded-full inline-block" style="background:#dc2626"></span> Delayed / Rejected</span>
        </div>
        <a x-show="selectedDriverId" :href="'/drivers/' + selectedDriverId + '/shipments'" class="text-royal-700 hover:underline">
            Open Full Driver Manifest &rarr;
        </a>
    </div>

    <!-- Main 2-Column Workspace -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">

        <!-- Left: Stops Sequencing & School Adder (5 Cols) -->
        <div class="lg:col-span-5 space-y-4">
            <div class="bg-white rounded-xl shadow-xs border border-slate-200/80 p-5 space-y-4">
                <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                    <div>
                        <h3 class="text-sm font-bold text-slate-800">Route Configuration</h3>
                        <p class="text-[11px] text-slate-500" x-show="selectedDriverName" x-text="'Showing assigned stops for ' + selectedDriverName"></p>
                    </div>
                    <span class="text-xs font-bold text-royal-600" x-text="stops.length + ' Schools Assigned'"></span>
                </div>

                <!-- Region & Live Driver Dropdowns (Dynamic Regions) -->
                <div class="grid grid-cols-2 gap-3 text-xs">
                    <div>
                        <label class="block font-bold text-slate-500 uppercase tracking-wider text-[10px] mb-1">Region Scope</label>
                        <select x-model="selectedRegion" :disabled="isRegionLocked"
                                class="w-full p-2 bg-slate-50 border border-slate-200 rounded-lg font-semibold text-slate-800">
                            <option value="All Regions" x-text="'All Regions (' + regions.length + ')'">All Regions</option>
                            <template x-for="reg in regions" :key="reg">
                                <option :value="reg" x-text="reg"></option>
                            </template>
                        </select>
                        <p x-show="regions.length === 0" x-cloak class="mt-1 text-[10px] text-amber-700 font-semibold">
                            No regions loaded yet &mdash; Upload this contract's Excel file to populate its regions and schools.
                        </p>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-500 uppercase tracking-wider text-[10px] mb-1">Field Driver &amp; Truck</label>
                        <select x-model="selectedDriverId" @change="loadDriverRoute()" class="w-full p-2 bg-slate-50 border border-slate-200 rounded-lg font-semibold text-slate-800">
                            <template x-for="d in drivers" :key="d.id">
                                <option :value="String(d.id)" x-text="d.name + ' (' + (d.truck_plate || 'Truck') + ')'"></option>
                            </template>
                        </select>
                    </div>
                </div>

                <!-- Quick Search Available Schools to Add Stop or Edit Pin -->
                <div class="space-y-1.5 text-xs">
                    <label class="block font-bold text-slate-500 uppercase tracking-wider text-[10px]">Quick Search Available School (ID or Name)</label>
                    <div class="flex gap-2">
                        <input type="text" x-model="schoolQuery" @input.debounce.300ms="searchSchools()"
                               placeholder="Search school name or 6-digit ID (e.g. Surallah, Bohol)..."
                               class="flex-1 px-3 py-1.5 bg-slate-50 border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-royal-500">
                    </div>
                    <div x-show="searchResults.length > 0" x-cloak class="max-h-48 overflow-y-auto border border-slate-200 rounded-lg divide-y divide-slate-100 bg-white shadow-md">
                        <template x-for="res in searchResults" :key="res.id">
                            <div class="p-2 flex items-center justify-between gap-2 hover:bg-blue-50">
                                <div class="min-w-0">
                                    <div class="flex items-center gap-1.5">
                                        <span class="font-bold text-slate-900 truncate" x-text="res.school_name"></span>
                                        <span x-show="!res.assigned_driver_id"
                                              class="px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-700 border border-emerald-200 text-[9px] font-bold flex-shrink-0">Available</span>
                                        <span x-show="res.assigned_driver_id && String(res.assigned_driver_id) === String(selectedDriverId)"
                                              class="px-1.5 py-0.5 rounded bg-royal-50 text-royal-700 border border-royal-200 text-[9px] font-bold flex-shrink-0">On this route</span>
                                        <span x-show="res.assigned_driver_id && String(res.assigned_driver_id) !== String(selectedDriverId)"
                                              class="px-1.5 py-0.5 rounded bg-amber-100 text-amber-900 border border-amber-300 text-[9px] font-bold flex-shrink-0"
                                              x-text="'Assigned: ' + (res.assigned_driver_name || 'Other Driver')"></span>
                                    </div>
                                    <div class="text-[10px] text-slate-500" x-text="res.school_id + ' • ' + res.municipality + ', ' + res.division + ' (' + res.region + ')'"></div>
                                </div>
                                <div class="flex gap-1 flex-shrink-0">
                                    <button x-show="!res.assigned_driver_id"
                                            @click="addStop(res, false)"
                                            class="px-2 py-1 bg-royal-600 text-white rounded text-[10px] font-bold hover:bg-royal-700">+ Stop</button>
                                    <button x-show="res.assigned_driver_id && String(res.assigned_driver_id) !== String(selectedDriverId)"
                                            @click="reassignAndAddStop(res)"
                                            class="px-2 py-1 bg-amber-600 text-white rounded text-[10px] font-bold hover:bg-amber-700"
                                            title="Transfer this school from its current driver">Reassign</button>
                                    <button @click="startPinEdit(res)" class="px-2 py-1 bg-amber-100 text-amber-900 rounded text-[10px] font-bold hover:bg-amber-200">Pin</button>
                                </div>
                            </div>
                        </template>
                    </div>
                </div>

                <!-- Stop List Items with Color-Coded Status Badges + Reordering + Adjust Pin -->
                <div class="space-y-2.5 pt-1 max-h-[320px] overflow-y-auto pr-1">
                    <div class="flex items-center justify-between">
                        <label class="block font-bold text-slate-500 uppercase tracking-wider text-[10px]">Assigned Schools / Route Stops</label>
                        <span x-show="loadingRoute" x-cloak class="text-[10px] font-bold text-royal-600">Loading driver stops...</span>
                    </div>

                    <div x-show="!loadingRoute && stops.length === 0" x-cloak
                         class="p-5 rounded-xl bg-slate-50 border border-dashed border-slate-300 text-center space-y-2">
                        <p class="text-xs font-bold text-slate-700"
                           x-text="'No schools currently assigned to ' + (selectedDriverName || 'this driver') + '.'"></p>
                        <p class="text-[11px] text-slate-500">
                            Click <strong>+ Assign Schools to Driver</strong> or use Quick Search above to add unassigned schools to this driver's route.
                        </p>
                    </div>

                    <template x-for="(stop, index) in stops" :key="String(stop.school_db_id || stop.id || stop.school_id)">
                        <div class="p-3 rounded-xl border transition flex items-center justify-between gap-2"
                             :class="editingPinSchool && editingPinSchool.school_id === stop.school_id
                                 ? 'bg-amber-50 border-amber-400 ring-2 ring-amber-200'
                                 : 'bg-slate-50 border-slate-200 hover:border-royal-400'">
                            <div class="flex items-center gap-3 min-w-0">
                                <!-- Dynamic Status Color-Coded Stop Badge -->
                                <div class="w-7 h-7 rounded-full text-white font-black text-xs flex items-center justify-center flex-shrink-0 shadow-xs border-2 border-white"
                                     :style="'background:' + statusHex(stop.stop_status || stop.delivery_status)"
                                     x-text="index + 1"></div>
                                <div class="min-w-0">
                                    <h4 class="text-xs font-bold text-slate-900 leading-tight truncate" x-text="stop.school_name"></h4>
                                    <p class="text-[11px] text-slate-500 truncate">
                                        ID: <span class="font-mono font-bold" x-text="stop.school_id"></span> &bull;
                                        <span x-text="stop.municipality + ', ' + stop.division"></span>
                                    </p>
                                    <div class="mt-1 flex flex-wrap items-center gap-2 text-[10px]">
                                        <select :value="normalizeStatus(stop.stop_status || stop.delivery_status)"
                                                @change="changeStopStatus(stop, $event.target.value)"
                                                class="px-1.5 py-0.5 rounded text-[10px] font-bold text-white border-0 cursor-pointer"
                                                :style="'background:' + statusHex(stop.stop_status || stop.delivery_status)">
                                            <option value="Done" class="bg-white text-slate-900">Done</option>
                                            <option value="In-Transit" class="bg-white text-slate-900">In-Transit</option>
                                            <option value="Pending" class="bg-white text-slate-900">Pending</option>
                                            <option value="Delayed" class="bg-white text-slate-900">Delayed</option>
                                            <option value="Rejected" class="bg-white text-slate-900">Rejected</option>
                                        </select>
                                        <span class="font-bold text-blue-700" x-text="Number(stop.total_cartons || 0) + ' Ctns'"></span>
                                        <button @click="startPinEdit(stop)" class="text-amber-700 hover:underline font-bold">📍 Pin</button>
                                    </div>
                                    <!-- Destination Weather Badge (Open-Meteo) -->
                                    <template x-if="getStopWeather(stop)">
                                        <div class="mt-1.5 flex flex-wrap items-center gap-1.5 text-[10px]">
                                            <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-md border font-bold"
                                                  :class="getStopWeather(stop).advisory?.active
                                                      ? 'bg-rose-50 border-rose-300 text-rose-800'
                                                      : (getStopWeather(stop).advisory?.level === 'caution'
                                                          ? 'bg-amber-50 border-amber-300 text-amber-900'
                                                          : 'bg-sky-50 border-sky-200 text-sky-900')">
                                                <span x-text="getStopWeather(stop).current?.icon || '🌤️'"></span>
                                                <span x-text="(getStopWeather(stop).current?.temperature_c ?? '--') + '°C'"></span>
                                                <span class="opacity-75" x-text="getStopWeather(stop).current?.short_label || ''"></span>
                                                <span class="font-mono" x-text="'• ' + (getStopWeather(stop).current?.rain_probability ?? 0) + '% rain'"></span>
                                                <span class="opacity-75" x-text="'• ' + (getStopWeather(stop).current?.wind_speed_kmh ?? 0) + ' km/h'"></span>
                                            </span>
                                            <span x-show="getStopWeather(stop).advisory?.active"
                                                  class="px-1.5 py-0.5 rounded bg-rose-600 text-white font-black text-[9px] uppercase"
                                                  x-text="'⚠ ' + (getStopWeather(stop).advisory?.title || 'Storm Warning')"></span>
                                        </div>
                                    </template>
                                    <!-- Reported Field / Weather Delay Badge -->
                                    <template x-if="stop.latest_delay">
                                        <div class="mt-1 flex flex-wrap items-center gap-1 text-[10px]">
                                            <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded bg-amber-100 border border-amber-300 text-amber-950 font-black text-[9px]"
                                                  x-text="(stop.latest_delay.icon || '⚠️') + ' Delay: ' + stop.latest_delay.category"></span>
                                            <span x-show="stop.latest_delay.notes" class="text-[10px] text-rose-700 font-semibold truncate max-w-[180px]"
                                                  x-text="stop.latest_delay.notes"></span>
                                        </div>
                                    </template>
                                </div>
                            </div>

                            <div class="flex flex-col gap-0.5 flex-shrink-0">
                                <button type="button" @click="moveUp(index)" :disabled="index === 0" title="Move stop up" aria-label="Move stop up"
                                        class="p-1 text-slate-500 hover:text-royal-600 hover:bg-slate-200 rounded disabled:opacity-25 disabled:cursor-not-allowed transition">
                                    <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="m18 15-6-6-6 6"/></svg>
                                </button>
                                <button type="button" @click="moveDown(index)" :disabled="index === stops.length - 1" title="Move stop down" aria-label="Move stop down"
                                        class="p-1 text-slate-500 hover:text-royal-600 hover:bg-slate-200 rounded disabled:opacity-25 disabled:cursor-not-allowed transition">
                                    <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6"/></svg>
                                </button>
                                <button type="button" @click="removeStop(index)" title="Remove stop" aria-label="Remove stop"
                                        class="p-1 text-rose-500 hover:text-rose-700 hover:bg-rose-50 rounded transition">
                                    <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/><path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/><line x1="10" x2="10" y1="11" y2="17"/><line x1="14" x2="14" y1="11" y2="17"/></svg>
                                </button>
                            </div>
                        </div>
                    </template>
                </div>

                <!-- Route Weather Risk Summary Banner (Pre-Dispatch Check) -->
                <div x-show="routeWeatherAdvisories.length > 0" x-cloak
                     class="p-3 bg-rose-50 border border-rose-300 rounded-xl text-xs text-rose-900 space-y-1">
                    <div class="font-black flex items-center gap-1.5 text-rose-800">
                        <span>⚠️</span>
                        <span x-text="'Destination Weather Advisory (' + routeWeatherAdvisories.length + ' stop' + (routeWeatherAdvisories.length > 1 ? 's' : '') + ' affected)'"></span>
                    </div>
                    <div class="text-[11px] space-y-0.5">
                        <template x-for="adv in routeWeatherAdvisories" :key="adv.school_id">
                            <div>
                                <strong x-text="adv.school_name"></strong>:
                                <span x-text="adv.title + (adv.reasons ? ' (' + adv.reasons + ')' : '')"></span>
                            </div>
                        </template>
                    </div>
                </div>

                <!-- Live OSRM Route Stats Summary -->
                <div class="p-3.5 bg-blue-50/70 border border-blue-200 rounded-xl grid grid-cols-3 text-center text-xs">
                    <div>
                        <span class="text-[10px] text-slate-500 uppercase font-bold block">OSRM Road Dist</span>
                        <span class="text-sm font-black text-royal-900" x-text="routeDistanceKm + ' km'"></span>
                    </div>
                    <div>
                        <span class="text-[10px] text-slate-500 uppercase font-bold block">Est. Drive Time</span>
                        <span class="text-sm font-black text-royal-900" x-text="routeDurationLabel"></span>
                    </div>
                    <div>
                        <span class="text-[10px] text-slate-500 uppercase font-bold block">Total Cartons</span>
                        <span class="text-sm font-black text-emerald-700" x-text="totalCartons + ' Ctns'"></span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Right: Interactive OSRM + Pin-Drop OpenStreetMap (7 Cols) -->
        <div class="lg:col-span-7 bg-white rounded-xl shadow-xs border border-slate-200/80 overflow-hidden flex flex-col">
            <div class="px-5 py-3.5 bg-slate-50 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2">
                <div class="flex items-center gap-2">
                    <i data-lucide="map" class="w-4 h-4 text-royal-600"></i>
                    <h3 class="text-xs font-bold text-slate-800 uppercase tracking-wider">Felt-Style OSRM Road Canvas &amp; Pin-Drop Editor</h3>
                </div>
                <span class="px-2 py-0.5 rounded text-[10px] font-bold"
                      :class="routingMode === 'osrm' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800'"
                      x-text="routingMode === 'osrm' ? 'Road-Snapped (OSRM GeoJSON)' : 'Offline Straight-Line Fallback'"></span>
            </div>

            <!-- Active Pin-Drop Editor Control Bar -->
            <div x-show="pinDropMode" x-cloak class="px-5 py-3 bg-amber-50 border-b border-amber-300 flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs">
                <div>
                    <div class="font-black text-amber-950 flex items-center gap-1.5">
                        <span>📍 Pin-Drop Active:</span>
                        <span class="text-royal-900" x-text="editingPinSchool ? editingPinSchool.school_name + ' (' + editingPinSchool.school_id + ')' : 'Select a school on the left'"></span>
                    </div>
                    <p class="text-[11px] text-amber-800 mt-0.5">
                        Click directly anywhere on the OSM map (or drag the orange pin) to set exact off-grid coordinates:
                        <strong class="font-mono text-slate-900" x-text="draftPinLat ? (draftPinLat.toFixed(6) + ', ' + draftPinLng.toFixed(6)) : 'Click map to drop pin'"></strong>
                    </p>
                    <div x-show="pinWeather" x-cloak class="mt-1.5 flex flex-wrap items-center gap-1.5 text-[11px]">
                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md border font-bold"
                              :class="pinWeather?.advisory?.active
                                  ? 'bg-rose-100 border-rose-300 text-rose-900'
                                  : 'bg-white border-sky-200 text-sky-900'">
                            <span x-text="pinWeather?.current?.icon || '🌤️'"></span>
                            <span x-text="(pinWeather?.current?.temperature_c ?? '--') + '°C • ' + (pinWeather?.current?.label || '')"></span>
                            <span class="font-mono text-[10px]" x-text="'• Rain ' + (pinWeather?.current?.rain_probability ?? 0) + '% (24h max ' + (pinWeather?.forecast_24h?.max_rain_probability ?? 0) + '%)'"></span>
                            <span class="text-[10px]" x-text="'• Wind ' + (pinWeather?.current?.wind_speed_kmh ?? 0) + ' km/h'"></span>
                        </span>
                        <span x-show="pinWeather?.advisory?.active"
                              class="px-2 py-0.5 rounded bg-rose-600 text-white font-black text-[10px]"
                              x-text="'⚠️ ' + (pinWeather?.advisory?.title || 'Weather Advisory')"></span>
                    </div>
                </div>
                <div class="flex items-center gap-2 flex-shrink-0">
                    <button @click="savePinCoordinates()" :disabled="!editingPinSchool || !draftPinLat || savingPin"
                            class="px-3.5 py-1.5 bg-royal-700 hover:bg-royal-800 text-white font-bold rounded-lg shadow-xs disabled:opacity-40 transition">
                        <span x-text="savingPin ? 'Saving...' : 'Save Pin Coordinates'"></span>
                    </button>
                    <button @click="cancelPinEdit()" class="px-2.5 py-1.5 bg-white border border-amber-300 text-amber-900 font-bold rounded-lg">Done</button>
                </div>
            </div>

            <!-- Leaflet Map Container -->
            <div id="plannerMap" class="w-full h-[540px] bg-slate-100 z-10" :class="pinDropMode ? 'cursor-crosshair' : ''"></div>
        </div>
    </div>

    <!-- MODAL: + ASSIGN SCHOOLS TO DRIVER (Region Coordinator Multi-Select) -->
    <div x-show="assignModalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/55 backdrop-blur-xs">
        <div class="w-full max-w-3xl bg-white rounded-2xl shadow-2xl border border-slate-200 overflow-hidden max-h-[88vh] flex flex-col">
            <div class="px-6 py-4 bg-royal-sidebar text-white flex items-center justify-between">
                <div>
                    <h3 class="text-sm font-bold" x-text="'+ Assign Available Schools to ' + (selectedDriverName || 'Driver Route')">+ Assign Available Schools to Driver Route</h3>
                    <p class="text-[11px] text-blue-200">Showing currently unassigned schools for this contract to prevent accidental double-assignment.</p>
                </div>
                <button @click="assignModalOpen = false" class="text-blue-200 hover:text-white text-lg">&times;</button>
            </div>

            <div class="p-4 bg-slate-50 border-b border-slate-200 space-y-2.5 text-xs">
                <div class="grid grid-cols-1 sm:grid-cols-12 gap-2">
                    <div class="sm:col-span-5">
                        <input type="text" x-model="modalSearch" @input.debounce.250ms="searchModalSchools()"
                               placeholder="Search School ID or Name..."
                               class="w-full px-3 py-2 bg-white border border-slate-300 rounded-lg">
                    </div>
                    <div class="sm:col-span-3">
                        <select x-model="modalRegion" :disabled="isRegionLocked" @change="modalDivision = ''; loadModalDivisions(); searchModalSchools()"
                                class="w-full px-2.5 py-2 bg-white border border-slate-300 rounded-lg font-semibold">
                            <option value="All Regions">All Regions</option>
                            <template x-for="reg in regions" :key="reg">
                                <option :value="reg" x-text="reg"></option>
                            </template>
                        </select>
                    </div>
                    <div class="sm:col-span-4">
                        <select x-model="modalDivision" @change="searchModalSchools()"
                                class="w-full px-2.5 py-2 bg-white border border-slate-300 rounded-lg font-semibold">
                            <option value="">All Divisions</option>
                            <template x-for="dv in modalDivisions" :key="dv">
                                <option :value="dv" x-text="dv"></option>
                            </template>
                        </select>
                    </div>
                </div>
                <div class="flex flex-wrap items-center justify-between gap-2 text-[11px]">
                    <span class="px-2 py-0.5 rounded-full font-bold border"
                          :class="modalShowAssignedToOthers ? 'bg-amber-50 text-amber-900 border-amber-300' : 'bg-emerald-50 text-emerald-800 border-emerald-200'"
                          x-text="modalShowAssignedToOthers ? 'Showing All Schools (Reassignment Mode)' : 'Available / Unassigned Schools Only'"></span>
                    <label class="flex items-center gap-1.5 cursor-pointer font-semibold text-slate-600">
                        <input type="checkbox" x-model="modalShowAssignedToOthers" @change="modalSelectedIds = []; searchModalSchools()"
                               class="w-3.5 h-3.5 rounded text-amber-600 border-slate-300">
                        <span>Show schools assigned to other drivers (for explicit reassignment)</span>
                    </label>
                </div>
            </div>

            <div class="flex-1 overflow-y-auto divide-y divide-slate-100">
                <div x-show="modalSchools.length === 0" class="p-8 text-center text-xs text-slate-500">
                    No available unassigned schools match your filter.
                </div>
                <template x-for="sc in modalSchools" :key="sc.id">
                    <label class="p-3 flex items-center justify-between gap-3 text-xs transition"
                           :class="(sc.assigned_driver_id && String(sc.assigned_driver_id) === String(selectedDriverId))
                               ? 'bg-slate-50 opacity-60 cursor-not-allowed'
                               : 'hover:bg-blue-50/50 cursor-pointer'">
                        <div class="flex items-center gap-3 min-w-0">
                            <input type="checkbox" :value="sc.id" x-model="modalSelectedIds"
                                   :disabled="Boolean(sc.assigned_driver_id && String(sc.assigned_driver_id) === String(selectedDriverId))"
                                   class="w-4 h-4 rounded text-royal-600 disabled:opacity-40">
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <span class="font-mono font-bold text-royal-700" x-text="sc.school_id"></span>
                                    <span class="font-bold text-slate-900 truncate" x-text="sc.school_name"></span>
                                    <span x-show="sc.assigned_driver_id && String(sc.assigned_driver_id) === String(selectedDriverId)"
                                          class="px-1.5 py-0.5 rounded bg-royal-50 text-royal-700 border border-royal-200 text-[9px] font-bold">
                                        Already assigned here
                                    </span>
                                    <span x-show="sc.assigned_driver_id && String(sc.assigned_driver_id) !== String(selectedDriverId)"
                                          class="px-1.5 py-0.5 rounded bg-amber-100 text-amber-900 border border-amber-300 text-[9px] font-bold"
                                          x-text="'Assigned to ' + (sc.assigned_driver_name || 'Another Driver')"></span>
                                </div>
                                <div class="text-[11px] text-slate-500" x-text="sc.municipality + ', ' + sc.division + ' (' + sc.region + ')'"></div>
                            </div>
                        </div>
                        <span class="px-2 py-0.5 bg-amber-50 text-amber-800 border border-amber-200 rounded font-bold text-[10px] flex-shrink-0"
                              x-text="Number(sc.total_cartons || 0) + ' ctns'"></span>
                    </label>
                </template>
            </div>

            <div class="p-4 bg-slate-50 border-t border-slate-200 flex items-center justify-between text-xs">
                <span class="font-bold text-royal-800" x-text="modalSelectedIds.length + ' school(s) selected'"></span>
                <div class="flex gap-2">
                    <button type="button" @click="assignModalOpen = false" class="px-4 py-2 bg-white border border-slate-300 rounded-lg font-bold text-slate-700">Cancel</button>
                    <button type="button" @click="commitModalAssign()" :disabled="modalSelectedIds.length === 0"
                            class="px-5 py-2 bg-royal-600 hover:bg-royal-700 text-white rounded-lg font-bold disabled:opacity-40">
                        Assign Selected Schools
                    </button>
                </div>
            </div>
        </div>
    </div>

</div>

<script>
function routePlannerApp() {
    return {
        authUser: window.__GKE_USER__ || null,
        activeProject: window.__GKE_PROJECT__ || null,
        regions: [],
        selectedRegion: 'All Regions',
        isRegionLocked: false,
        drivers: [],
        selectedDriverId: '',
        contractNo: (window.__GKE_PROJECT__?.contract_no) || '2025-BLR4(001)-BVI-CB002-C171, C173 & C174',
        lotNo: (window.__GKE_PROJECT__?.cargo_type) || 'LOT NO. 2, 9 & 11',
        stops: [],
        routingMode: 'osrm',
        routeDistanceKm: '0.0',
        routeDurationLabel: 'Calculating...',
        schoolQuery: '',
        searchResults: [],
        pinDropMode: false,
        editingPinSchool: null,
        draftPinLat: null,
        draftPinLng: null,
        savingPin: false,
        dispatching: false,
        loadingRoute: false,
        routeLoadSeq: 0,
        renderSeq: 0,
        weatherByCoord: {},
        pinWeather: null,

        // Multi-select Assign Schools modal
        assignModalOpen: false,
        modalSearch: '',
        modalRegion: 'All Regions',
        modalDivision: '',
        modalDivisions: [],
        modalSchools: [],
        modalSelectedIds: [],
        modalShowAssignedToOthers: false,

        get selectedDriverName() {
            const d = this.drivers.find(x => String(x.id) === String(this.selectedDriverId));
            return d ? d.name : '';
        },

        map: null,
        markersLayer: null,
        routeLayer: null,
        draftPinMarker: null,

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
        get routeWeatherAdvisories() {
            const out = [];
            for (const s of this.stops) {
                const w = this.getStopWeather(s);
                if (w?.advisory?.active) {
                    out.push({
                        school_id: s.school_id,
                        school_name: s.school_name,
                        title: w.advisory.title || 'Severe Weather Advisory',
                        reasons: (w.advisory.reasons || []).join(', ')
                    });
                }
            }
            return out;
        },
        async fetchWeatherForCoord(lat, lng) {
            const k = this.coordWeatherKey(lat, lng);
            if (!k) return null;
            if (this.weatherByCoord[k]) return this.weatherByCoord[k];
            try {
                const res = await fetch(`/api/v1/weather?lat=${encodeURIComponent(Number(lat))}&lng=${encodeURIComponent(Number(lng))}`);
                if (res.ok) {
                    const data = await res.json();
                    this.weatherByCoord = { ...this.weatherByCoord, [k]: data };
                    return data;
                }
            } catch (_) {}
            return null;
        },
        async fetchWeatherForStops() {
            const uniqueCoords = new Map();
            for (const s of this.stops) {
                const k = this.coordWeatherKey(s.latitude, s.longitude);
                if (k && !this.weatherByCoord[k] && !uniqueCoords.has(k)) {
                    uniqueCoords.set(k, { lat: Number(s.latitude), lng: Number(s.longitude) });
                }
            }
            if (uniqueCoords.size === 0) return;
            await Promise.all([...uniqueCoords.values()].map(c => this.fetchWeatherForCoord(c.lat, c.lng)));
        },

        async init() {
            if (this.authUser && this.authUser.role === 'Region Coordinator' && this.authUser.assigned_region && this.authUser.assigned_region !== 'All Regions') {
                this.isRegionLocked = true;
                this.selectedRegion = this.authUser.assigned_region;
                this.modalRegion = this.authUser.assigned_region;
            }

            this.map = L.map('plannerMap').setView([6.42, 124.55], 10);
            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                attribution: '&copy; OpenStreetMap contributors | GKE OSRM Road Engine',
                maxZoom: 19
            }).addTo(this.map);

            this.markersLayer = L.layerGroup().addTo(this.map);
            this.routeLayer = L.layerGroup().addTo(this.map);

            this.map.on('click', (e) => {
                if (!this.pinDropMode) return;
                if (!this.editingPinSchool && this.stops.length > 0) this.editingPinSchool = this.stops[0];
                if (!this.editingPinSchool) return;
                this.placeDraftPin(e.latlng.lat, e.latlng.lng);
            });

            // Load dynamic regions & drivers
            const [rRes, dRes] = await Promise.all([fetch('/api/v1/regions'), fetch('/api/v1/drivers')]);
            if (rRes.ok) {
                const rData = await rRes.json();
                this.regions = rData.regions || [];
                if (rData.project) {
                    this.activeProject = rData.project;
                    this.contractNo = rData.project.contract_no || this.contractNo;
                    this.lotNo = rData.project.cargo_type || this.lotNo;
                }
            }
            if (dRes.ok) {
                this.drivers = (await dRes.json()).drivers || [];
                if (this.drivers.length > 0) this.selectedDriverId = String(this.drivers[0].id);
            }

            await this.loadDriverRoute();

            const urlP = new URLSearchParams(window.location.search);
            const pinSid = urlP.get('pin_school');
            if (pinSid) {
                const res = await fetch('/api/v1/schools?q=' + encodeURIComponent(pinSid) + '&limit=5&region=NATIONWIDE');
                if (res.ok) {
                    const data = await res.json();
                    const found = (data.schools || []).find(s => s.school_id === pinSid) || data.schools?.[0];
                    if (found) this.startPinEdit(found);
                }
            }
            this.$nextTick(() => lucide.createIcons());
        },

        async loadDriverRoute() {
            const seq = ++this.routeLoadSeq;
            this.renderSeq++;
            this.loadingRoute = true;

            // Immediately clear previous driver's stops, markers, and polyline
            this.stops = [];
            this.searchResults = [];
            this.cancelPinEdit();
            if (this.markersLayer) this.markersLayer.clearLayers();
            if (this.routeLayer) this.routeLayer.clearLayers();
            this.routeDistanceKm = '0.0';
            this.routeDurationLabel = this.selectedDriverId ? 'Loading...' : 'No driver selected';

            if (!this.selectedDriverId) {
                this.loadingRoute = false;
                return;
            }

            try {
                const res = await fetch(`/api/v1/drivers/${encodeURIComponent(this.selectedDriverId)}/shipments`);
                if (seq !== this.routeLoadSeq) return;
                if (res.ok) {
                    const data = await res.json();
                    if (seq !== this.routeLoadSeq) return;
                    this.stops = (data.stops || []).map(s => ({ ...s, id: s.school_db_id || s.id }));
                    if (!this.isRegionLocked && data.driver?.assigned_region && data.driver.assigned_region !== 'All Regions' && this.regions.includes(data.driver.assigned_region)) {
                        this.selectedRegion = data.driver.assigned_region;
                        this.modalRegion = data.driver.assigned_region;
                    }
                    await this.renderRouteMap();
                    if (this.stops.length > 0) {
                        this.fetchWeatherForStops();
                    }
                } else {
                    this.stops = [];
                    await this.renderRouteMap();
                }
            } finally {
                if (seq === this.routeLoadSeq) {
                    this.loadingRoute = false;
                }
            }
        },

        async changeStopStatus(stop, newStatus) {
            stop.stop_status = newStatus;
            stop.delivery_status = newStatus;
            const sid = stop.school_db_id || stop.id;
            if (this.selectedDriverId && sid) {
                await fetch(`/api/v1/drivers/${this.selectedDriverId}/stops/${sid}/status`, {
                    method: 'PATCH',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ status: newStatus })
                });
            }
            await this.renderRouteMap();
        },

        async searchSchools() {
            const q = this.schoolQuery.trim();
            if (q.length < 2) { this.searchResults = []; return; }
            const regionParam = this.isRegionLocked ? this.selectedRegion : 'NATIONWIDE';
            const res = await fetch(`/api/v1/schools?q=${encodeURIComponent(q)}&region=${encodeURIComponent(regionParam)}&limit=12`);
            if (res.ok) this.searchResults = (await res.json()).schools || [];
        },

        async addStop(school, forceReassign = false) {
            if (!this.selectedDriverId) {
                window.gkeNotify?.('Select a field driver first.', 'warning');
                return;
            }
            if (this.stops.some(s => String(s.school_id) === String(school.school_id))) {
                this.schoolQuery = '';
                this.searchResults = [];
                return;
            }
            const res = await fetch(`/api/v1/drivers/${encodeURIComponent(this.selectedDriverId)}/assign-schools`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ school_ids: [Number(school.id)], force_reassign: forceReassign })
            });
            const data = await res.json().catch(() => ({}));
            if (!res.ok) {
                window.gkeNotify?.(data.error || 'Could not assign school to driver.', 'warning', 'Already Assigned');
                return;
            }
            this.schoolQuery = '';
            this.searchResults = [];
            await this.loadDriverRoute();
            window.gkeNotify?.(`Assigned ${school.school_name} to ${this.selectedDriverName || 'driver'}.`, 'success', 'School Assigned');
        },

        async reassignAndAddStop(school) {
            const curOwner = school.assigned_driver_name || 'another driver';
            if (!confirm(`"${school.school_name}" is currently assigned to ${curOwner}. Reassign it to ${this.selectedDriverName || 'this driver'}?`)) {
                return;
            }
            await this.addStop(school, true);
        },

        async removeStop(idx) {
            if (idx < 0 || idx >= this.stops.length) return;
            const target = this.stops[idx];
            const sid = target.school_db_id || target.id;
            this.stops = this.stops.filter((_, i) => i !== idx);
            await this.renderRouteMap();
            if (this.selectedDriverId && sid) {
                await fetch(`/api/v1/drivers/${encodeURIComponent(this.selectedDriverId)}/stops/${encodeURIComponent(sid)}`, {
                    method: 'DELETE'
                });
                window.gkeNotify?.(`Removed ${target.school_name} from ${this.selectedDriverName || 'driver'} (now available for assignment).`, 'info', 'Stop Removed');
            }
        },
        moveUp(i) {
            if (i <= 0 || i >= this.stops.length) return;
            const next = [...this.stops];
            const tmp = next[i - 1];
            next[i - 1] = next[i];
            next[i] = tmp;
            this.stops = next;
            this.renderRouteMap();
        },
        moveDown(i) {
            if (i < 0 || i >= this.stops.length - 1) return;
            const next = [...this.stops];
            const tmp = next[i + 1];
            next[i + 1] = next[i];
            next[i] = tmp;
            this.stops = next;
            this.renderRouteMap();
        },

        async openAssignModal() {
            this.modalSelectedIds = [];
            this.modalShowAssignedToOthers = false;
            this.modalRegion = this.selectedRegion;
            this.assignModalOpen = true;
            await this.loadModalDivisions();
            await this.searchModalSchools();
        },
        async loadModalDivisions() {
            const p = new URLSearchParams();
            if (this.modalRegion && this.modalRegion !== 'All Regions') p.set('region', this.modalRegion);
            const res = await fetch('/api/v1/dashboard/analytics?' + p.toString());
            if (res.ok) this.modalDivisions = [...new Set(((await res.json()).divisions || []).map(d => d.division))].sort();
        },
        async searchModalSchools() {
            const p = new URLSearchParams({
                q: this.modalSearch,
                region: this.modalRegion,
                division: this.modalDivision,
                limit: 40
            });
            if (!this.modalShowAssignedToOthers) {
                p.set('unassigned_only', '1');
            }
            const res = await fetch('/api/v1/schools?' + p.toString());
            if (res.ok) this.modalSchools = (await res.json()).schools || [];
        },
        async commitModalAssign() {
            if (!this.selectedDriverId || this.modalSelectedIds.length === 0) return;
            const selectedNumeric = this.modalSelectedIds.map(Number);
            const reassignTargets = this.modalSchools.filter(sc =>
                selectedNumeric.includes(Number(sc.id))
                && sc.assigned_driver_id
                && String(sc.assigned_driver_id) !== String(this.selectedDriverId)
            );
            let forceReassign = false;
            if (reassignTargets.length > 0) {
                const names = reassignTargets.slice(0, 3).map(s => `${s.school_name} (${s.assigned_driver_name})`).join(', ');
                if (!confirm(`${reassignTargets.length} selected school(s) are already assigned to another driver (${names}). Reassign them to ${this.selectedDriverName || 'this driver'}?`)) {
                    return;
                }
                forceReassign = true;
            }
            const res = await fetch(`/api/v1/drivers/${encodeURIComponent(this.selectedDriverId)}/assign-schools`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ school_ids: selectedNumeric, force_reassign: forceReassign })
            });
            const data = await res.json().catch(() => ({}));
            if (!res.ok) {
                window.gkeNotify?.(data.error || 'Failed to assign selected schools.', 'error', 'Assignment Blocked');
                return;
            }
            this.assignModalOpen = false;
            await this.loadDriverRoute();
            window.gkeNotify?.(`Assigned ${selectedNumeric.length} school(s) to ${this.selectedDriverName || 'driver route'}.`, 'success', 'Schools Assigned');
        },

        togglePinDropMode() {
            this.pinDropMode = !this.pinDropMode;
            if (this.pinDropMode && !this.editingPinSchool && this.stops.length > 0) this.startPinEdit(this.stops[0]);
            else if (!this.pinDropMode) this.cancelPinEdit();
        },
        startPinEdit(school) {
            this.pinDropMode = true;
            this.editingPinSchool = school;
            this.searchResults = [];
            this.placeDraftPin(Number(school.latitude), Number(school.longitude));
            this.map.setView([Number(school.latitude), Number(school.longitude)], 14);
        },
        placeDraftPin(lat, lng) {
            this.draftPinLat = Number(lat);
            this.draftPinLng = Number(lng);
            this.fetchWeatherForCoord(this.draftPinLat, this.draftPinLng).then(w => { if (w) this.pinWeather = w; });
            if (this.draftPinMarker) this.map.removeLayer(this.draftPinMarker);
            const pinIcon = L.divIcon({
                className: 'pin-drop-marker',
                html: `<div style="background:#f59e0b;color:#0f172a;width:34px;height:34px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-weight:900;font-size:16px;border:3px solid white;box-shadow:0 4px 12px rgba(0,0,0,0.45);">📍</div>`,
                iconSize: [34, 34],
                iconAnchor: [17, 17]
            });
            this.draftPinMarker = L.marker([this.draftPinLat, this.draftPinLng], { icon: pinIcon, draggable: true }).addTo(this.map);
            this.draftPinMarker.bindPopup(`<b>Adjusting Pin: ${this.editingPinSchool?.school_name || ''}</b>`).openPopup();
            this.draftPinMarker.on('dragend', (ev) => {
                const p = ev.target.getLatLng();
                this.draftPinLat = p.lat;
                this.draftPinLng = p.lng;
                this.fetchWeatherForCoord(p.lat, p.lng).then(w => { if (w) this.pinWeather = w; });
            });
        },
        cancelPinEdit() {
            this.pinDropMode = false;
            this.editingPinSchool = null;
            this.draftPinLat = null;
            this.draftPinLng = null;
            this.pinWeather = null;
            if (this.draftPinMarker) { this.map.removeLayer(this.draftPinMarker); this.draftPinMarker = null; }
        },
        async savePinCoordinates() {
            if (!this.editingPinSchool || !this.draftPinLat) return;
            this.savingPin = true;
            try {
                const sid = this.editingPinSchool.school_db_id || this.editingPinSchool.id;
                const res = await fetch(`/api/v1/schools/${sid}/coordinates`, {
                    method: 'PATCH',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ latitude: this.draftPinLat, longitude: this.draftPinLng })
                });
                if (!res.ok) { window.gkeNotify?.('Failed to save coordinates', 'error'); return; }
                for (const s of this.stops) {
                    if (s.school_id === this.editingPinSchool.school_id) {
                        s.latitude = this.draftPinLat;
                        s.longitude = this.draftPinLng;
                        s.pin_verified = 1;
                    }
                }
                window.gkeNotify?.(`Saved coordinates (${this.draftPinLat.toFixed(6)}, ${this.draftPinLng.toFixed(6)}) for ${this.editingPinSchool.school_name}.`, 'success', 'Pin Saved');
                this.cancelPinEdit();
                await this.renderRouteMap();
            } finally {
                this.savingPin = false;
            }
        },

        async renderRouteMap() {
            const rSeq = ++this.renderSeq;
            this.markersLayer.clearLayers();
            this.routeLayer.clearLayers();
            if (this.stops.length === 0) {
                this.routeDistanceKm = '0.0';
                this.routeDurationLabel = '0 Stops';
                return;
            }

            const latlngs = [];
            this.stops.forEach((stop, index) => {
                const lat = Number(stop.latitude);
                const lng = Number(stop.longitude);
                const color = this.statusHex(stop.stop_status || stop.delivery_status);
                const stLabel = this.normalizeStatus(stop.stop_status || stop.delivery_status);
                latlngs.push([lat, lng]);

                const markerIcon = L.divIcon({
                    className: 'custom-pin',
                    html: `<div style="background:${color};color:white;width:30px;height:30px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-weight:900;font-size:12px;border:3px solid white;box-shadow:0 3px 8px rgba(0,0,0,0.45);">${index + 1}</div>`,
                    iconSize: [30, 30],
                    iconAnchor: [15, 15]
                });

                const w = this.getStopWeather(stop);
                const wLine = w ? `<br>Weather: <strong>${w.current?.icon || ''} ${w.current?.temperature_c ?? '--'}°C (${w.current?.label || ''})</strong> • Rain ${w.current?.rain_probability ?? 0}%${w.advisory?.active ? ` <span style="color:#dc2626;font-weight:900;">⚠ ${w.advisory.title}</span>` : ''}` : '';
                L.marker([lat, lng], { icon: markerIcon })
                    .bindPopup(`<b>Stop ${index + 1}: ${stop.school_name}</b><br>ID: ${stop.school_id}<br>Status: <strong style="color:${color}">${stLabel}</strong><br>${stop.municipality}, ${stop.division}<br>Cartons: ${Number(stop.total_cartons || 0)}${wLine}`)
                    .addTo(this.markersLayer);
            });

            if (latlngs.length === 1) {
                this.map.setView(latlngs[0], 13);
                this.routeDistanceKm = '0.0';
                this.routeDurationLabel = '1 Stop';
                return;
            }

            const coordStr = this.stops.map(s => `${Number(s.longitude)},${Number(s.latitude)}`).join(';');
            let osrmOk = false;
            if (navigator.onLine) {
                try {
                    const ctrl = new AbortController();
                    const timer = setTimeout(() => ctrl.abort(), 8000);
                    const resp = await fetch(`https://router.project-osrm.org/route/v1/driving/${coordStr}?overview=full&geometries=geojson`, { signal: ctrl.signal });
                    clearTimeout(timer);
                    if (rSeq !== this.renderSeq) return;
                    if (resp.ok) {
                        const data = await resp.json();
                        if (rSeq !== this.renderSeq) return;
                        if (data.code === 'Ok' && data.routes?.[0]?.geometry) {
                            const route = data.routes[0];
                            L.geoJSON(route.geometry, { style: { color: '#ffffff', weight: 9, opacity: 0.9 } }).addTo(this.routeLayer);
                            const mainRoad = L.geoJSON(route.geometry, { style: { color: '#2563eb', weight: 5, opacity: 0.95, lineJoin: 'round' } }).addTo(this.routeLayer);
                            this.routeDistanceKm = (route.distance / 1000).toFixed(1);
                            const mins = Math.round(route.duration / 60);
                            this.routeDurationLabel = mins >= 60 ? `${Math.floor(mins/60)}h ${mins%60}m` : `${mins} mins`;
                            this.routingMode = 'osrm';
                            this.map.fitBounds(mainRoad.getBounds(), { padding: [45, 45] });
                            osrmOk = true;
                        }
                    }
                } catch (_) {}
            }

            if (rSeq !== this.renderSeq) return;
            if (!osrmOk) {
                this.routingMode = 'fallback';
                const fallbackLine = L.polyline(latlngs, { color: '#d97706', weight: 4, opacity: 0.85, dashArray: '8, 8' }).addTo(this.routeLayer);
                this.map.fitBounds(fallbackLine.getBounds(), { padding: [45, 45] });
                let km = 0;
                for (let i = 1; i < latlngs.length; i++) km += this.map.distance(latlngs[i - 1], latlngs[i]) / 1000;
                this.routeDistanceKm = km.toFixed(1);
                this.routeDurationLabel = `~${Math.max(15, Math.round((km / 45) * 60))} mins (est)`;
            }
        },

        async dispatchRoute() {
            if (this.stops.length === 0) { window.gkeNotify?.('Add at least one school stop.', 'warning'); return; }
            this.dispatching = true;
            try {
                const drv = this.drivers.find(d => String(d.id) === String(this.selectedDriverId));
                const res = await fetch('/api/v1/routes/dispatch', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        name: `${this.selectedRegion} Multi-Stop Route`,
                        region: this.selectedRegion,
                        driver_id: Number(this.selectedDriverId) || null,
                        truck_plate: drv?.truck_plate || 'LAU 3764',
                        total_distance_km: Number(this.routeDistanceKm) || 0,
                        stop_school_ids: this.stops.map(s => s.school_db_id || s.id),
                        stop_statuses: this.stops.map(s => this.normalizeStatus(s.stop_status || s.delivery_status))
                    })
                });
                const data = await res.json().catch(() => ({}));
                if (res.ok) {
                    window.gkeNotify?.(`Route dispatched to ${drv?.name || 'Driver'} with ${this.stops.length} assigned stop(s) (${this.routeDistanceKm} km).`, 'success', 'Route Dispatched');
                } else {
                    window.gkeNotify?.(data.error || 'Could not dispatch route.', 'error', 'Dispatch Blocked');
                }
            } finally {
                this.dispatching = false;
            }
        }
    };
}
</script>
@endsection

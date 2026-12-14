@extends('layouts.admin')

@section('title', 'Shipments & School Deliveries')
@section('page_title', 'Deliveries & Shipments Management')

@section('content')
<div class="space-y-6" x-data="shipmentsApp()" x-init="init()">

    <!-- Filter banner when viewing a specific driver -->
    <div x-show="driverFilterId" x-cloak class="p-4 bg-royal-900 text-white rounded-xl flex items-center justify-between text-xs shadow-sm">
        <div>
            <span class="font-bold text-blue-200">Filtered by Driver:</span>
            <strong class="ml-1 text-sm" x-text="filteredDriverName || ('Driver #' + driverFilterId)"></strong>
        </div>
        <div class="flex items-center gap-2">
            <a :href="'/drivers/' + driverFilterId + '/shipments'" class="px-3 py-1.5 bg-emerald-500 text-slate-950 font-black rounded-lg">Open Driver School Manifest &rarr;</a>
            <a href="/shipments" class="px-3 py-1.5 bg-white/15 hover:bg-white/25 rounded-lg font-bold">Clear Filter</a>
        </div>
    </div>

    <!-- Top KPI Cards -->
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
        <div class="p-4 bg-white rounded-xl shadow-xs border border-slate-200/80">
            <div class="p-2 bg-blue-50 text-blue-600 rounded-lg inline-flex mb-1"><i data-lucide="package" class="w-5 h-5"></i></div>
            <div class="text-2xl font-black text-slate-800" x-text="shipments.length">0</div>
            <p class="text-xs font-semibold text-slate-500">Total Shipments</p>
        </div>
        <div class="p-4 bg-white rounded-xl shadow-xs border border-slate-200/80">
            <div class="p-2 bg-emerald-50 text-emerald-600 rounded-lg inline-flex mb-1"><i data-lucide="check-circle" class="w-5 h-5"></i></div>
            <div class="text-2xl font-black text-emerald-700" x-text="shipments.filter(s => s.status === 'Completed' || s.status === 'Delivered').length">0</div>
            <p class="text-xs font-semibold text-slate-500">Delivered &amp; Verified</p>
        </div>
        <div class="p-4 bg-white rounded-xl shadow-xs border border-slate-200/80">
            <div class="p-2 bg-blue-50 text-blue-600 rounded-lg inline-flex mb-1"><i data-lucide="truck" class="w-5 h-5"></i></div>
            <div class="text-2xl font-black text-blue-700" x-text="shipments.filter(s => s.status === 'In-Transit').length">0</div>
            <p class="text-xs font-semibold text-slate-500">In Transit on Route</p>
        </div>
        <button type="button" @click="activeTab = 'Delayed'"
                class="p-4 bg-white rounded-xl shadow-xs border text-left transition hover:border-rose-300 hover:bg-rose-50/30"
                :class="activeTab === 'Delayed' ? 'border-rose-400 ring-2 ring-rose-100' : 'border-slate-200/80'">
            <div class="p-2 bg-rose-50 text-rose-600 rounded-lg inline-flex mb-1"><i data-lucide="alert-triangle" class="w-5 h-5"></i></div>
            <div class="text-2xl font-black text-rose-700" x-text="delayedAlertCount">0</div>
            <p class="text-xs font-semibold text-slate-500">Delayed / Alert</p>
        </button>
    </div>

    <!-- Filter & Search Toolbar -->
    <div class="p-4 bg-white rounded-xl shadow-xs border border-slate-200/80 space-y-3">
        <div class="flex flex-wrap items-center gap-3 border-b border-slate-100 pb-3 text-xs font-bold">
            <button @click="activeTab = 'all'" :class="activeTab === 'all' ? 'text-royal-600 border-b-2 border-royal-600 pb-1' : 'text-slate-500'">
                All Shipments (<span x-text="shipments.length"></span>)
            </button>
            <button @click="activeTab = 'In-Transit'" :class="activeTab === 'In-Transit' ? 'text-royal-600 border-b-2 border-royal-600 pb-1' : 'text-slate-500'">
                In-Transit
            </button>
            <button @click="activeTab = 'Completed'" :class="activeTab === 'Completed' ? 'text-royal-600 border-b-2 border-royal-600 pb-1' : 'text-slate-500'">
                Delivered / Completed
            </button>
            <button @click="activeTab = 'Delayed'"
                    class="inline-flex items-center gap-1.5"
                    :class="activeTab === 'Delayed' ? 'text-rose-700 border-b-2 border-rose-600 pb-1' : 'text-slate-500 hover:text-rose-700'">
                <span>Delayed</span>
                <span x-show="delayedAlertCount > 0" x-cloak
                      class="px-1.5 py-0.5 rounded-full bg-rose-600 text-white text-[10px] font-black leading-none"
                      x-text="delayedAlertCount"></span>
            </button>
        </div>

        <div class="flex flex-col md:flex-row md:items-center justify-between gap-3 text-xs">
            <div class="flex flex-1 items-center gap-2">
                <div class="relative flex-1 max-w-sm">
                    <i data-lucide="search" class="absolute w-4 h-4 -translate-y-1/2 left-3 top-1/2 text-slate-400"></i>
                    <input type="text" x-model="searchQuery" placeholder="Search tracking #, batch, driver, plate, region..."
                           class="w-full py-1.5 pl-9 pr-3 bg-slate-50 border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-royal-500" />
                </div>
            </div>

            <div class="flex items-center gap-2">
                <a href="/api/v1/excel/export" class="flex items-center gap-1.5 px-3 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold rounded-lg transition">
                    <i data-lucide="download" class="w-3.5 h-3.5"></i>
                    <span>Export Excel</span>
                </a>
                <button @click="openNewShipmentModal()" class="flex items-center gap-1.5 px-4 py-2 bg-royal-600 hover:bg-royal-700 text-white font-bold rounded-lg transition shadow-sm">
                    <i data-lucide="plus" class="w-4 h-4"></i>
                    <span>+ New Shipment</span>
                </button>
            </div>
        </div>
    </div>

    <!-- Delayed Schools & Reported Weather / Field Issues Panel (Shown in Delayed tab) -->
    <div x-show="activeTab === 'Delayed'" x-cloak
         class="bg-white rounded-xl shadow-xs border border-rose-200 overflow-hidden">
        <div class="px-5 py-3.5 bg-gradient-to-r from-rose-50 via-amber-50/70 to-white border-b border-rose-200 flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center gap-2">
                <span class="px-2 py-0.5 rounded-full bg-rose-600 text-white text-[10px] font-black uppercase">⚠ Delayed Schools</span>
                <h3 class="text-xs font-black text-rose-950 uppercase tracking-wider">
                    Reported Weather &amp; Field Issues (<span x-text="filteredFieldDelays.length"></span>)
                </h3>
            </div>
            <div class="flex items-center gap-1.5 text-[11px] font-bold">
                <button type="button" @click="delayStatusFilter = 'all'"
                        class="px-2.5 py-1 rounded-lg border transition"
                        :class="delayStatusFilter === 'all' ? 'bg-slate-900 text-white border-slate-900' : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-50'">
                    All (<span x-text="fieldDelays.length"></span>)
                </button>
                <button type="button" @click="delayStatusFilter = 'active'"
                        class="px-2.5 py-1 rounded-lg border transition"
                        :class="delayStatusFilter === 'active' ? 'bg-rose-600 text-white border-rose-600' : 'bg-white text-rose-700 border-rose-200 hover:bg-rose-50'">
                    Active (<span x-text="activeFieldDelays.length"></span>)
                </button>
                <button type="button" @click="delayStatusFilter = 'resolved'"
                        class="px-2.5 py-1 rounded-lg border transition"
                        :class="delayStatusFilter === 'resolved' ? 'bg-emerald-600 text-white border-emerald-600' : 'bg-white text-emerald-700 border-emerald-200 hover:bg-emerald-50'">
                    Issue Resolved (<span x-text="resolvedFieldDelays.length"></span>)
                </button>
            </div>
        </div>

        <div x-show="filteredFieldDelays.length === 0" class="p-8 text-center text-xs text-slate-500">
            <div class="text-2xl mb-1">✅</div>
            <div class="font-bold text-slate-700">No delayed school reports matching this filter.</div>
            <p class="text-[11px] text-slate-400 mt-0.5">When a driver submits a weather or field delay from the Driver PWA, the delayed school appears here immediately.</p>
        </div>

        <div x-show="filteredFieldDelays.length > 0" class="overflow-x-auto">
            <table class="w-full text-xs text-left">
                <thead class="text-slate-500 uppercase tracking-wider bg-slate-50 border-b border-slate-100 text-[10px]">
                    <tr>
                        <th class="py-3 px-4">Delayed School &amp; Region</th>
                        <th class="py-3 px-4">Reported Issue &amp; Field Note</th>
                        <th class="py-3 px-4">Driver &amp; Dispatch</th>
                        <th class="py-3 px-4">Reported At</th>
                        <th class="py-3 px-4">Status</th>
                        <th class="py-3 px-4 text-right">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <template x-for="dl in filteredFieldDelays" :key="dl.id">
                        <tr class="transition" :class="dl.status === 'Resolved' ? 'bg-emerald-50/25 hover:bg-emerald-50/45' : 'hover:bg-rose-50/30'">
                            <td class="py-3 px-4">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <span x-show="dl.school_code" class="px-1.5 py-0.5 bg-royal-50 text-royal-800 rounded font-mono font-bold text-[10px]" x-text="dl.school_code"></span>
                                    <span class="font-bold text-slate-900" x-text="dl.school_name || (dl.tracking_number ? ('Shipment ' + dl.tracking_number) : 'Active Field Route')"></span>
                                </div>
                                <div class="flex flex-wrap items-center gap-1.5 mt-1 text-[10px] text-slate-500">
                                    <span x-show="dl.region" class="px-1.5 py-0.5 bg-slate-100 text-slate-700 rounded font-bold" x-text="dl.region"></span>
                                    <span x-show="dl.municipality || dl.division" x-text="[dl.municipality, dl.division].filter(Boolean).join(', ')"></span>
                                </div>
                            </td>
                            <td class="py-3 px-4 max-w-xs">
                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md border font-black text-[10px]"
                                      :class="dl.status === 'Resolved' ? 'bg-emerald-100 border-emerald-300 text-emerald-900' : 'bg-rose-100 border-rose-300 text-rose-900'"
                                      x-text="(dl.icon || '⚠️') + ' ' + dl.category"></span>
                                <p x-show="dl.notes" class="text-[11px] text-slate-700 mt-1 whitespace-pre-line" x-text="dl.notes"></p>
                                <div x-show="dl.latitude !== null && dl.longitude !== null" class="text-[10px] font-mono text-slate-400 mt-0.5"
                                     x-text="'GPS: ' + Number(dl.latitude).toFixed(5) + ', ' + Number(dl.longitude).toFixed(5)"></div>
                            </td>
                            <td class="py-3 px-4">
                                <div class="font-bold text-slate-900" x-text="dl.driver_name || 'Field Driver'"></div>
                                <div class="text-[10px] font-mono text-slate-500" x-text="dl.truck_plate || 'No plate assigned'"></div>
                                <div x-show="dl.tracking_number" class="text-[10px] font-mono font-bold text-royal-700 mt-0.5" x-text="dl.tracking_number"></div>
                                <div x-show="!dl.tracking_number" class="text-[10px] text-slate-400 mt-0.5">Route Dispatch</div>
                            </td>
                            <td class="py-3 px-4 font-mono text-[11px] text-slate-600 whitespace-nowrap"
                                x-text="(dl.reported_at || '').slice(0, 16).replace('T', ' ')"></td>
                            <td class="py-3 px-4">
                                <template x-if="dl.status !== 'Resolved'">
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-rose-600 text-white text-[10px] font-black">
                                        <span>●</span>
                                        <span>Delayed</span>
                                    </span>
                                </template>
                                <template x-if="dl.status === 'Resolved'">
                                    <div class="space-y-0.5">
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-emerald-600 text-white text-[10px] font-black">
                                            <span>✓</span>
                                            <span>Issue Resolved</span>
                                        </span>
                                        <div class="text-[10px] text-emerald-800 font-semibold"
                                             x-text="(dl.resolved_by_name ? 'By ' + dl.resolved_by_name : 'Resolved') + (dl.resolved_at ? ' • ' + dl.resolved_at.slice(0, 16).replace('T', ' ') : '')"></div>
                                        <div x-show="dl.resolution_notes" class="text-[10px] text-slate-600 italic max-w-[200px]" x-text="dl.resolution_notes"></div>
                                    </div>
                                </template>
                            </td>
                            <td class="py-3 px-4 text-right whitespace-nowrap space-x-1">
                                <button type="button"
                                        x-show="dl.status !== 'Resolved' && canResolveDelays"
                                        @click="openResolveModal(dl)"
                                        class="px-2.5 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg font-bold text-[10px] shadow-xs transition">
                                    ✓ Issue Resolved
                                </button>
                                <a x-show="dl.school_code"
                                   :href="'/routes?pin_school=' + encodeURIComponent(dl.school_code)"
                                   class="px-2 py-1.5 bg-royal-50 hover:bg-royal-100 text-royal-800 rounded-lg font-bold text-[10px] inline-block">
                                    Route
                                </a>
                                <a x-show="dl.school_code"
                                   :href="'/schools?q=' + encodeURIComponent(dl.school_code)"
                                   class="px-2 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-lg font-bold text-[10px] inline-block">
                                    School
                                </a>
                            </td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Shipments Table -->
    <div x-show="activeTab !== 'Delayed' || filteredShipments.length > 0"
         class="bg-white rounded-xl shadow-xs border border-slate-200/80 overflow-hidden">
        <div class="px-5 py-3.5 border-b border-slate-100 flex items-center justify-between">
            <h3 class="text-xs font-bold text-slate-800 uppercase tracking-wider">Active DepEd Shipments (<span x-text="filteredShipments.length"></span>)</h3>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-xs text-left">
                <thead class="text-slate-400 uppercase tracking-wider bg-slate-50 border-b border-slate-100 text-[10px]">
                    <tr>
                        <th class="py-3 px-4">Tracking # / Batch</th>
                        <th class="py-3 px-4">Region &amp; Origin Hub</th>
                        <th class="py-3 px-4">Contract &amp; Lots</th>
                        <th class="py-3 px-4">Driver &amp; Vehicle</th>
                        <th class="py-3 px-4">Schools / Cartons</th>
                        <th class="py-3 px-4">Dispatch &bull; ETA</th>
                        <th class="py-3 px-4">Status</th>
                        <th class="py-3 px-4 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <template x-for="s in filteredShipments" :key="s.id">
                        <tr class="hover:bg-slate-50/80 transition">
                            <td class="py-3 px-4">
                                <div class="font-bold text-royal-700 font-mono" x-text="s.tracking_number"></div>
                                <div class="text-[10px] text-slate-400 font-mono" x-text="s.batch_number"></div>
                            </td>
                            <td class="py-3 px-4">
                                <span class="px-2 py-0.5 bg-royal-50 text-royal-800 rounded font-bold text-[10px]" x-text="s.region || 'All Regions'"></span>
                                <div class="text-[11px] text-slate-600 mt-0.5" x-text="s.origin_hub"></div>
                            </td>
                            <td class="py-3 px-4">
                                <div class="font-bold text-amber-800" x-text="s.lot_no"></div>
                                <div class="text-[10px] font-mono text-slate-500 truncate max-w-[180px]" x-text="s.contract_no"></div>
                            </td>
                            <td class="py-3 px-4">
                                <div class="font-bold text-slate-900" x-text="s.driver_name"></div>
                                <span class="mt-0.5 inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-slate-100 border border-slate-200 text-[10px] font-mono font-semibold text-slate-700">
                                    <i data-lucide="truck" class="w-3 h-3 text-slate-500"></i>
                                    <span x-text="s.vehicle_plate || 'Unassigned'"></span>
                                </span>
                            </td>
                            <td class="py-3 px-4">
                                <div class="font-bold text-slate-800" x-text="(s.school_count || 0) + ' School(s)'"></div>
                                <div class="text-[10px] text-slate-500 font-mono" x-text="(s.total_cartons || 0) + ' cartons'"></div>
                            </td>
                            <td class="py-3 px-4 font-mono text-[11px]">
                                <div class="font-semibold text-slate-800" x-text="s.dispatch_date"></div>
                                <div class="text-slate-400" x-text="'ETA: ' + s.estimated_completion"></div>
                            </td>
                            <td class="py-3 px-4">
                                <span class="px-2 py-0.5 text-[10px] font-bold rounded-full text-white"
                                      :style="'background:' + statusHex(s.status)"
                                      x-text="'● ' + s.status"></span>
                                <template x-if="s.latest_delay">
                                    <div class="mt-1.5 max-w-[210px]">
                                        <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded bg-amber-100 border border-amber-300 text-amber-950 font-black text-[9px]"
                                              :title="(s.latest_delay.notes || '') + ' (' + (s.latest_delay.reported_at || '').slice(0, 16).replace('T', ' ') + ')'"
                                              x-text="(s.latest_delay.icon || '⚠️') + ' ' + s.latest_delay.category"></span>
                                        <div x-show="s.latest_delay.notes"
                                             class="text-[10px] text-rose-700 font-semibold truncate mt-0.5"
                                             x-text="s.latest_delay.notes"></div>
                                    </div>
                                </template>
                            </td>
                            <td class="py-3 px-4 text-right whitespace-nowrap space-x-1">
                                <a x-show="s.driver_id" :href="'/drivers/' + s.driver_id + '/shipments?shipment_id=' + s.id"
                                   class="px-2 py-1 bg-royal-50 hover:bg-royal-100 text-royal-800 rounded font-bold text-[10px]">Manifest</a>
                                <a :href="s.vehicle_id ? ('/tracking?vehicle=' + s.vehicle_id) : '/tracking'"
                                   class="px-2 py-1 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded font-bold text-[10px]">Track</a>
                                <a href="/pod-audit" class="px-2 py-1 bg-emerald-50 hover:bg-emerald-100 text-emerald-800 rounded font-bold text-[10px]">POD</a>
                            </td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>
    </div>

    <!-- MODAL: + NEW SHIPMENT (Creates Shipment & Assigns Driver, Vehicle, Region & Target DepEd Schools) -->
    <div x-show="newModalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/55 backdrop-blur-xs">
        <div class="w-full max-w-3xl bg-white rounded-2xl shadow-2xl border border-slate-200 overflow-hidden max-h-[90vh] flex flex-col">
            <div class="px-6 py-4 bg-royal-sidebar text-white flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <i data-lucide="package-plus" class="w-5 h-5 text-emerald-300"></i>
                    <h3 class="text-sm font-bold">Create New DepEd Shipment &amp; Assign Schools</h3>
                </div>
                <button @click="newModalOpen = false" class="text-blue-200 hover:text-white text-lg">&times;</button>
            </div>

            <form @submit.prevent="submitShipment()" class="p-6 overflow-y-auto flex-1 space-y-4 text-xs">
                <div x-show="formError" x-cloak class="p-2.5 bg-rose-50 border border-rose-200 text-rose-700 rounded-lg font-bold" x-text="formError"></div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label class="block font-bold text-slate-600 mb-1">Tracking Number *</label>
                        <input type="text" x-model="form.tracking_number" required class="w-full px-3 py-2 border border-slate-300 rounded-lg font-mono font-bold">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-600 mb-1">Batch Number *</label>
                        <input type="text" x-model="form.batch_number" required class="w-full px-3 py-2 border border-slate-300 rounded-lg font-mono">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-600 mb-1">Region *</label>
                        <select x-model="form.region" @change="searchSchools()" required class="w-full px-3 py-2 border border-slate-300 rounded-lg font-semibold">
                            <option value="All Regions">All Regions</option>
                            <template x-for="reg in regions" :key="reg">
                                <option :value="reg" x-text="reg"></option>
                            </template>
                        </select>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-slate-600 mb-1">Assign Field Driver *</label>
                        <select x-model="form.driver_id" required @change="autoPickVehicle()" class="w-full px-3 py-2 border border-slate-300 rounded-lg font-semibold">
                            <option value="">Select Driver...</option>
                            <template x-for="d in drivers" :key="d.id">
                                <option :value="d.id" x-text="d.name + ' (' + (d.assigned_region || 'All') + ')'"></option>
                            </template>
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-600 mb-1">Assigned Vehicle</label>
                        <div class="w-full min-h-[38px] px-3 py-2 rounded-lg border flex items-center justify-between gap-2"
                             :class="selectedDriverVehicleLabel ? 'bg-royal-50/70 border-royal-200 text-royal-950' : 'bg-slate-50 border-slate-200 text-slate-500'">
                            <div class="flex items-center gap-2 min-w-0">
                                <i data-lucide="truck" class="w-4 h-4 flex-shrink-0" :class="selectedDriverVehicleLabel ? 'text-royal-600' : 'text-slate-400'"></i>
                                <span class="font-semibold truncate" x-text="selectedDriverVehicleLabel || 'No vehicle assigned to this driver'"></span>
                            </div>
                            <span x-show="selectedDriverVehicleLabel"
                                  class="px-2 py-0.5 rounded-full bg-white border border-royal-200 text-[10px] font-bold text-royal-700 flex-shrink-0">
                                Auto-assigned
                            </span>
                        </div>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label class="block font-bold text-slate-600 mb-1">Origin Hub *</label>
                        <input type="text" x-model="form.origin_hub" required class="w-full px-3 py-2 border border-slate-300 rounded-lg">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-600 mb-1">Dispatch Date *</label>
                        <input type="date" x-model="form.dispatch_date" required class="w-full px-3 py-2 border border-slate-300 rounded-lg font-mono">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-600 mb-1">Est. Completion *</label>
                        <input type="date" x-model="form.estimated_completion" required class="w-full px-3 py-2 border border-slate-300 rounded-lg font-mono">
                    </div>
                </div>

                <!-- Target DepEd Schools Picker -->
                <div class="border border-slate-200 rounded-xl overflow-hidden">
                    <div class="p-3 bg-slate-50 border-b border-slate-200 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                        <span class="font-black uppercase text-[10px] tracking-wider text-royal-800">
                            Select Target DepEd Schools (<span x-text="form.school_ids.length"></span> selected)
                        </span>
                        <input type="text" x-model="schoolSearch" @input.debounce.250ms="searchSchools()"
                               placeholder="Search School ID or Name in region..."
                               class="px-3 py-1.5 bg-white border border-slate-300 rounded-lg text-xs w-64">
                    </div>
                    <div class="max-h-44 overflow-y-auto divide-y divide-slate-100">
                        <template x-for="sc in candidateSchools" :key="sc.id">
                            <label class="p-2.5 flex items-center justify-between gap-2 hover:bg-blue-50 cursor-pointer">
                                <div class="flex items-center gap-2 min-w-0">
                                    <input type="checkbox" :value="sc.id" x-model="form.school_ids" class="w-4 h-4 rounded text-royal-600">
                                    <div class="min-w-0">
                                        <span class="font-mono font-bold text-royal-700 mr-1" x-text="sc.school_id"></span>
                                        <span class="font-bold text-slate-900" x-text="sc.school_name"></span>
                                        <span class="block text-[10px] text-slate-500" x-text="sc.municipality + ', ' + sc.division"></span>
                                    </div>
                                </div>
                                <span class="text-[10px] font-mono font-bold text-amber-800 flex-shrink-0" x-text="Number(sc.total_cartons || 0) + ' ctns'"></span>
                            </label>
                        </template>
                    </div>
                </div>

                <div class="pt-3 border-t flex justify-end gap-2">
                    <button type="button" @click="newModalOpen = false" class="px-4 py-2 bg-slate-100 rounded-lg font-bold text-slate-700">Cancel</button>
                    <button type="submit" :disabled="saving" class="px-5 py-2 bg-royal-600 hover:bg-royal-700 text-white rounded-lg font-bold shadow-xs">
                        <span x-text="saving ? 'Creating Shipment...' : 'Create & Dispatch Shipment'"></span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL: MARK DELAYED ISSUE RESOLVED -->
    <div x-show="resolveModalOpen" x-cloak @keydown.escape.window="if (resolveModalOpen) resolveModalOpen = false"
         class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/55 backdrop-blur-xs">
        <div @click.away="resolveModalOpen = false"
             class="w-full max-w-md bg-white rounded-2xl shadow-2xl border border-slate-200 overflow-hidden">
            <div class="px-5 py-3.5 bg-gradient-to-r from-emerald-700 to-emerald-600 text-white flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <span class="text-base">✅</span>
                    <h3 class="text-sm font-black">Mark Delay Issue as Resolved</h3>
                </div>
                <button type="button" @click="resolveModalOpen = false" class="text-emerald-100 hover:text-white text-xl leading-none">&times;</button>
            </div>
            <form @submit.prevent="confirmResolveDelay()" class="p-5 space-y-4 text-xs">
                <div x-show="resolveError" x-cloak class="p-2.5 bg-rose-50 border border-rose-200 text-rose-700 rounded-lg font-bold" x-text="resolveError"></div>

                <div class="p-3 rounded-xl bg-slate-50 border border-slate-200 space-y-1">
                    <div class="font-black text-slate-900"
                         x-text="(resolvingDelay?.school_name || resolvingDelay?.tracking_number || 'Active Field Route') + (resolvingDelay?.school_code ? ' (' + resolvingDelay.school_code + ')' : '')"></div>
                    <div class="flex flex-wrap items-center gap-1.5">
                        <span class="px-1.5 py-0.5 rounded bg-rose-100 text-rose-900 font-black text-[10px]"
                              x-text="(resolvingDelay?.icon || '⚠️') + ' ' + (resolvingDelay?.category || '')"></span>
                        <span class="text-slate-600 font-semibold" x-text="resolvingDelay?.driver_name || 'Field Driver'"></span>
                    </div>
                    <p x-show="resolvingDelay?.notes" class="text-[11px] text-slate-600 pt-1" x-text="resolvingDelay?.notes"></p>
                </div>

                <div>
                    <label class="block font-bold text-slate-700 mb-1">Resolution Note (Optional)</label>
                    <textarea x-model="resolutionNotes" rows="3" maxlength="500"
                              placeholder="e.g. Heavy rain subsided, alternate bridge open — driver resumed school delivery..."
                              class="w-full px-3 py-2 border border-slate-300 rounded-xl text-xs focus:outline-none focus:ring-2 focus:ring-emerald-500"></textarea>
                    <p class="text-[10px] text-slate-400 mt-1">
                        Confirming will mark this report as <strong>Issue Resolved</strong>, restore the route stop / shipment status, and notify the regional operations chat.
                    </p>
                </div>

                <div class="pt-2 border-t border-slate-100 flex justify-end gap-2">
                    <button type="button" @click="resolveModalOpen = false"
                            class="px-4 py-2 bg-slate-100 hover:bg-slate-200 rounded-lg font-bold text-slate-700">Cancel</button>
                    <button type="submit" :disabled="resolving"
                            class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg font-black shadow-xs disabled:opacity-60">
                        <span x-text="resolving ? 'Saving...' : '✓ Confirm Issue Resolved'"></span>
                    </button>
                </div>
            </form>
        </div>
    </div>

</div>

<script>
function shipmentsApp() {
    return {
        authUser: window.__GKE_USER__ || null,
        activeProject: window.__GKE_PROJECT__ || null,
        regions: [],
        shipments: [],
        fieldDelays: [],
        drivers: [],
        vehicles: [],
        activeTab: 'all',
        delayStatusFilter: 'all',
        searchQuery: '',
        driverFilterId: '',
        filteredDriverName: '',
        newModalOpen: false,
        saving: false,
        formError: '',
        resolveModalOpen: false,
        resolvingDelay: null,
        resolutionNotes: '',
        resolving: false,
        resolveError: '',
        schoolSearch: '',
        candidateSchools: [],
        form: {
            tracking_number: '',
            batch_number: '',
            contract_no: (window.__GKE_PROJECT__?.contract_no) || '',
            lot_no: (window.__GKE_PROJECT__?.cargo_type) || 'LOT NO. 2, 9 & 11',
            region: 'All Regions',
            driver_id: '',
            vehicle_id: '',
            origin_hub: 'GKE Cebu Central Logistics Hub',
            dispatch_date: new Date().toISOString().slice(0, 10),
            estimated_completion: new Date(Date.now() + 2 * 86400000).toISOString().slice(0, 10),
            remarks: '',
            school_ids: []
        },

        statusHex(st) {
            const s = String(st || '').toLowerCase();
            if (s === 'done' || s === 'delivered' || s === 'completed') return '#16a34a';
            if (s === 'in-transit' || s === 'en route') return '#2563eb';
            if (s === 'delayed' || s === 'rejected') return '#dc2626';
            return '#d97706';
        },

        get canResolveDelays() {
            const r = String(this.authUser?.role || '').toLowerCase();
            return !r.includes('driver');
        },

        get activeFieldDelays() {
            return this.fieldDelays.filter(d => d.status !== 'Resolved');
        },

        get resolvedFieldDelays() {
            return this.fieldDelays.filter(d => d.status === 'Resolved');
        },

        get delayedAlertCount() {
            const standaloneDelayedShipments = this.shipments.filter(s => s.status === 'Delayed' && !s.latest_delay).length;
            return this.activeFieldDelays.length + standaloneDelayedShipments;
        },

        get filteredFieldDelays() {
            const q = this.searchQuery.toLowerCase().trim();
            return this.fieldDelays.filter(d => {
                if (this.delayStatusFilter === 'active' && d.status === 'Resolved') return false;
                if (this.delayStatusFilter === 'resolved' && d.status !== 'Resolved') return false;
                if (!q) return true;
                return (d.school_name || '').toLowerCase().includes(q)
                    || (d.school_code || '').toLowerCase().includes(q)
                    || (d.region || '').toLowerCase().includes(q)
                    || (d.division || '').toLowerCase().includes(q)
                    || (d.municipality || '').toLowerCase().includes(q)
                    || (d.driver_name || '').toLowerCase().includes(q)
                    || (d.truck_plate || '').toLowerCase().includes(q)
                    || (d.category || '').toLowerCase().includes(q)
                    || (d.notes || '').toLowerCase().includes(q)
                    || (d.tracking_number || '').toLowerCase().includes(q);
            });
        },

        get filteredShipments() {
            const q = this.searchQuery.toLowerCase().trim();
            return this.shipments.filter(s => {
                if (this.activeTab !== 'all') {
                    if (this.activeTab === 'Completed' && !['Completed', 'Delivered', 'Done'].includes(s.status)) return false;
                    if (this.activeTab !== 'Completed' && s.status !== this.activeTab) return false;
                }
                if (!q) return true;
                return (s.tracking_number || '').toLowerCase().includes(q)
                    || (s.batch_number || '').toLowerCase().includes(q)
                    || (s.driver_name || '').toLowerCase().includes(q)
                    || (s.vehicle_plate || '').toLowerCase().includes(q)
                    || (s.region || '').toLowerCase().includes(q);
            });
        },

        async init() {
            const urlP = new URLSearchParams(window.location.search);
            this.driverFilterId = urlP.get('driver_id') || '';
            const reqTab = (urlP.get('tab') || '').trim();
            if (['all', 'In-Transit', 'Completed', 'Delayed'].includes(reqTab)) {
                this.activeTab = reqTab;
            }
            await Promise.all([this.loadRegions(), this.loadShipments(), this.loadFieldDelays(), this.loadDrivers(), this.loadVehicles()]);
            if (this.driverFilterId) {
                const match = this.drivers.find(d => String(d.id) === String(this.driverFilterId));
                if (match) this.filteredDriverName = match.name;
            }
            if (window.location.pathname === '/shipments/create' || urlP.get('new') === '1') {
                this.openNewShipmentModal();
            }
            this.$nextTick(() => lucide.createIcons());
        },
        async loadRegions() {
            const res = await fetch('/api/v1/regions');
            if (res.ok) {
                const data = await res.json();
                this.regions = data.regions || [];
                if (data.project) this.activeProject = data.project;
            }
        },
        async loadShipments() {
            const q = this.driverFilterId ? '?driver_id=' + encodeURIComponent(this.driverFilterId) : '';
            const res = await fetch('/api/v1/shipments' + q);
            if (res.ok) {
                const data = await res.json();
                this.shipments = data.shipments || [];
            }
        },
        async loadFieldDelays() {
            const p = new URLSearchParams({ status: 'all', limit: '100' });
            if (this.driverFilterId) p.set('driver_id', this.driverFilterId);
            const res = await fetch('/api/v1/field-delays?' + p.toString());
            if (res.ok) {
                const data = await res.json();
                this.fieldDelays = data.delays || [];
            }
        },
        openResolveModal(delay) {
            this.resolvingDelay = delay;
            this.resolutionNotes = '';
            this.resolveError = '';
            this.resolveModalOpen = true;
        },
        async confirmResolveDelay() {
            if (!this.resolvingDelay) return;
            this.resolving = true;
            this.resolveError = '';
            try {
                const res = await fetch(`/api/v1/field-delays/${encodeURIComponent(this.resolvingDelay.id)}/resolve`, {
                    method: 'PATCH',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ resolution_notes: this.resolutionNotes })
                });
                const data = await res.json();
                if (!res.ok) {
                    this.resolveError = data.error || 'Failed to mark issue as resolved.';
                    return;
                }
                const targetName = this.resolvingDelay.school_name || this.resolvingDelay.tracking_number || 'Field Route';
                this.resolveModalOpen = false;
                this.resolvingDelay = null;
                this.resolutionNotes = '';
                await Promise.all([this.loadFieldDelays(), this.loadShipments()]);
                window.gkeNotify?.(`Issue Resolved — ${targetName} delay has been cleared and regional chat notified.`, 'success', 'Delay Resolved');
            } catch (err) {
                this.resolveError = err?.message || 'Network error while resolving issue.';
            } finally {
                this.resolving = false;
            }
        },
        async loadDrivers() {
            const res = await fetch('/api/v1/drivers');
            if (res.ok) this.drivers = (await res.json()).drivers || [];
        },
        async loadVehicles() {
            const res = await fetch('/api/v1/vehicles');
            if (res.ok) this.vehicles = (await res.json()).vehicles || [];
        },
        get selectedDriverVehicle() {
            const d = this.drivers.find(x => String(x.id) === String(this.form.driver_id));
            if (!d) return null;
            return this.vehicles.find(v =>
                (d.assigned_vehicle_id && String(v.id) === String(d.assigned_vehicle_id))
                || String(v.assigned_driver_id) === String(d.id)
            ) || null;
        },
        get selectedDriverVehicleLabel() {
            const v = this.selectedDriverVehicle;
            if (v) return `${v.plate_number} • ${v.truck_code} (${v.vehicle_type})`;
            const d = this.drivers.find(x => String(x.id) === String(this.form.driver_id));
            if (d?.truck_plate) return d.truck_plate;
            return '';
        },
        openNewShipmentModal() {
            const rand = Math.floor(1000 + Math.random() * 9000);
            const code = this.activeProject?.code || 'GKE';
            this.form = {
                tracking_number: `GKE-${code}-${rand}`,
                batch_number: `${code}-BATCH-${rand}`,
                contract_no: this.activeProject?.contract_no || '2025-BLR4(001)-BVI-CB002-C171, C173 & C174',
                lot_no: this.activeProject?.cargo_type || 'LOT NO. 2, 9 & 11',
                region: this.regions[0] || 'All Regions',
                driver_id: this.drivers[0]?.id ? String(this.drivers[0].id) : '',
                vehicle_id: '',
                origin_hub: 'GKE Cebu Central Logistics Hub',
                dispatch_date: new Date().toISOString().slice(0, 10),
                estimated_completion: new Date(Date.now() + 2 * 86400000).toISOString().slice(0, 10),
                remarks: '',
                school_ids: []
            };
            this.autoPickVehicle();
            this.formError = '';
            this.newModalOpen = true;
            this.searchSchools();
            this.$nextTick(() => lucide.createIcons());
        },
        autoPickVehicle() {
            const d = this.drivers.find(x => String(x.id) === String(this.form.driver_id));
            const v = this.selectedDriverVehicle;
            this.form.vehicle_id = v ? String(v.id) : (d?.assigned_vehicle_id ? String(d.assigned_vehicle_id) : '');
            if (d?.assigned_region && d.assigned_region !== 'All Regions') {
                this.form.region = d.assigned_region;
                this.searchSchools();
            }
        },
        async searchSchools() {
            const p = new URLSearchParams({ q: this.schoolSearch, region: this.form.region, limit: 30 });
            const res = await fetch('/api/v1/schools?' + p.toString());
            if (res.ok) this.candidateSchools = (await res.json()).schools || [];
        },
        async submitShipment() {
            this.saving = true;
            this.formError = '';
            try {
                const res = await fetch('/api/v1/shipments', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        ...this.form,
                        driver_id: Number(this.form.driver_id),
                        vehicle_id: this.form.vehicle_id ? Number(this.form.vehicle_id) : null,
                        school_ids: this.form.school_ids.map(Number)
                    })
                });
                const data = await res.json();
                if (!res.ok) {
                    this.formError = data.error || 'Failed to create shipment.';
                    return;
                }
                this.newModalOpen = false;
                await this.loadShipments();
                window.gkeNotify?.(`Shipment ${this.form.tracking_number} created with ${this.form.school_ids.length} assigned school(s).`, 'success', 'Shipment Dispatched');
            } finally {
                this.saving = false;
            }
        }
    };
}
</script>
@endsection

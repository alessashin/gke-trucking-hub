<!DOCTYPE html>
<html lang="en" class="h-full" :class="isDark ? 'dark bg-slate-950 text-slate-100' : 'bg-slate-100 text-slate-900'" x-data="driverApp()" x-init="init()">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>GKE Field Driver PWA - DepEd Delivery, OSRM &amp; Live Dispatch</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            darkMode: 'class',
            theme: {
                extend: {
                    colors: {
                        royal: {
                            50: '#eff6ff',
                            100: '#dbeafe',
                            500: '#3b82f6',
                            600: '#2563eb',
                            700: '#1d4ed8',
                            800: '#1e40af',
                            900: '#1e3a8a',
                            950: '#0e265c'
                        }
                    }
                }
            }
        }
    </script>
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.13.8/dist/cdn.min.js"></script>
    <script src="https://unpkg.com/lucide@latest"></script>
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
    <style>
        [x-cloak] { display: none !important; }
        .touch-none { touch-action: none; }
    </style>
    <script>
        window.__GKE_USER__ = {{ $authUserJson ?? 'null' }};
    </script>
</head>
<body class="h-full font-sans antialiased flex justify-center selection:bg-blue-600 selection:text-white">

    <!-- Mobile Screen Wrapper -->
    <div class="w-full max-w-md flex flex-col h-full border-x shadow-2xl relative transition-colors duration-200"
         :class="isDark ? 'bg-slate-900 border-slate-800' : 'bg-white border-slate-300'">

        <!-- Top Header Status Bar -->
        <header class="p-3 bg-gradient-to-r from-royal-950 via-royal-900 to-indigo-900 text-white flex items-center justify-between border-b border-blue-900 shadow-sm">
            <div class="flex items-center gap-2 min-w-0">
                <div class="w-8 h-8 rounded-lg bg-blue-600 flex items-center justify-center font-black text-xs shadow-inner border border-blue-400 flex-shrink-0">
                    GKE
                </div>
                <div class="min-w-0">
                    <h1 class="text-xs font-black tracking-tight leading-tight truncate">GKE Field Driver PWA</h1>
                    <p class="text-[10px] text-blue-200 truncate" x-text="(authUser?.name || 'Ramon Dela Cruz') + ' • ' + (authUser?.truck_plate || 'LAU 3764')"></p>
                </div>
            </div>

            <div class="flex items-center gap-1.5 flex-shrink-0">
                <button @click="toggleTheme()" class="p-1.5 rounded-lg border bg-white/10 hover:bg-white/20 border-white/20 text-white" title="Toggle Sunlight / Dark Mode">
                    <i x-show="!isDark" data-lucide="sun" class="w-3.5 h-3.5 text-amber-300"></i>
                    <i x-show="isDark" data-lucide="moon" class="w-3.5 h-3.5 text-blue-300"></i>
                </button>

                <button @click="toggleOffline()" class="px-2 py-1 rounded text-[10px] font-bold transition flex items-center gap-1"
                        :class="isOnline ? 'bg-emerald-500/20 text-emerald-300 border border-emerald-400/50' : 'bg-rose-500/20 text-rose-300 border border-rose-400/50'">
                    <span class="w-1.5 h-1.5 rounded-full" :class="isOnline ? 'bg-emerald-400 animate-pulse' : 'bg-rose-400'"></span>
                    <span x-text="isOnline ? 'ONLINE' : 'OFFLINE'"></span>
                </button>

                <button @click="logout()" class="px-2 py-1 rounded-lg bg-rose-500/25 hover:bg-rose-600/50 border border-rose-400/30 text-rose-100 text-[10px] font-bold flex items-center gap-1" title="Sign Out">
                    <i data-lucide="log-out" class="w-3 h-3"></i>
                    <span>Sign Out</span>
                </button>
            </div>
        </header>

        <!-- Scrollable Body -->
        <main class="flex-1 overflow-y-auto p-3.5 space-y-4">

            <!-- 1. MY SHIFT PROGRESS DASHBOARD CARD -->
            <div class="rounded-2xl p-4 bg-gradient-to-br from-royal-900 via-royal-800 to-blue-700 text-white shadow-lg border border-blue-600/40 space-y-3">
                <div class="flex items-center justify-between">
                    <div class="flex items-center gap-1.5">
                        <i data-lucide="gauge" class="w-4 h-4 text-emerald-300"></i>
                        <h2 class="text-xs font-black uppercase tracking-wider">My Shift Progress</h2>
                    </div>
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-black"
                          :class="offlineQueue.length > 0 ? 'bg-amber-400 text-slate-950' : 'bg-emerald-400/25 text-emerald-200 border border-emerald-400/40'"
                          x-text="offlineQueue.length > 0 ? (offlineQueue.length + ' Pending Sync') : '● Synced Live'"></span>
                </div>

                <div class="grid grid-cols-3 gap-2 text-center">
                    <div class="bg-white/10 rounded-xl p-2.5 border border-white/15">
                        <div class="text-lg font-black leading-none">
                            <span x-text="completedStopsCount"></span><span class="text-xs text-blue-200 font-bold">/<span x-text="stops.length"></span></span>
                        </div>
                        <div class="text-[10px] text-blue-200 font-semibold mt-1">Stops Done</div>
                        <div class="text-[9px] text-amber-300 font-bold" x-text="remainingStopsCount + ' Remaining'"></div>
                    </div>
                    <div class="bg-white/10 rounded-xl p-2.5 border border-white/15">
                        <div class="text-lg font-black leading-none text-emerald-300" x-text="cartonsDeliveredCount"></div>
                        <div class="text-[10px] text-blue-200 font-semibold mt-1">Cartons Deliv.</div>
                        <div class="text-[9px] text-blue-200" x-text="'of ' + totalShiftCartons + ' ctns'"></div>
                    </div>
                    <div class="bg-white/10 rounded-xl p-2.5 border border-white/15 flex flex-col justify-between">
                        <div class="text-lg font-black leading-none" :class="offlineQueue.length > 0 ? 'text-amber-300' : 'text-emerald-300'" x-text="offlineQueue.length"></div>
                        <div class="text-[10px] text-blue-200 font-semibold mt-1">Sync Queue</div>
                        <button x-show="offlineQueue.length > 0" @click="syncNow()" class="mt-0.5 px-1.5 py-0.5 bg-amber-400 text-slate-950 rounded text-[9px] font-black">Sync Now</button>
                        <span x-show="offlineQueue.length === 0" class="text-[9px] text-emerald-300 font-bold">Up to date</span>
                    </div>
                </div>

                <div>
                    <div class="flex justify-between text-[10px] font-bold text-blue-100 mb-1">
                        <span>Route Completion</span>
                        <span x-text="shiftPct + '%'"></span>
                    </div>
                    <div class="w-full h-2 bg-royal-950/60 rounded-full overflow-hidden">
                        <div class="h-full bg-gradient-to-r from-emerald-400 to-sky-300 rounded-full transition-all duration-500"
                             :style="'width: ' + shiftPct + '%'"></div>
                    </div>
                </div>
            </div>

            <!-- 2. COORDINATOR & SCHOOL CONTACT BAR -->
            <div class="rounded-xl p-3.5 border shadow-sm space-y-2.5"
                 :class="isDark ? 'bg-slate-950 border-slate-800' : 'bg-white border-slate-200'">
                <div class="flex items-center justify-between">
                    <span class="text-[10px] font-black uppercase tracking-wider text-royal-600 flex items-center gap-1">
                        <i data-lucide="headset" class="w-3.5 h-3.5"></i>
                        <span>Coordinator &amp; School Contact Bar</span>
                    </span>
                    <button @click="openChat()"
                            class="px-2.5 py-1 bg-royal-600 hover:bg-royal-700 text-white rounded-lg text-[10px] font-bold flex items-center gap-1 shadow-xs transition">
                        <i data-lucide="message-circle" class="w-3.5 h-3.5"></i>
                        <span>Live Chat</span>
                        <span x-show="chatTotalUnread > 0" class="px-1.5 bg-rose-500 text-white rounded-full text-[9px] font-black" x-text="chatTotalUnread"></span>
                        <span x-show="chatTotalUnread === 0" class="w-1.5 h-1.5 rounded-full bg-emerald-300"></span>
                    </button>
                </div>

                <div class="p-2.5 rounded-lg border flex items-center justify-between gap-2"
                     :class="isDark ? 'bg-slate-900 border-slate-800' : 'bg-blue-50/60 border-blue-100'">
                    <div class="min-w-0">
                        <div class="text-[10px] font-bold uppercase text-royal-600">Region Coordinator</div>
                        <div class="text-xs font-bold truncate" x-text="coordinator.name"></div>
                        <div class="text-[10px] font-mono opacity-75" x-text="coordinator.phone"></div>
                    </div>
                    <div class="flex items-center gap-1.5 flex-shrink-0">
                        <a :href="'tel:' + cleanPhone(coordinator.phone)" class="px-2.5 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg text-[10px] font-bold flex items-center gap-1">
                            <i data-lucide="phone" class="w-3 h-3"></i><span>Call</span>
                        </a>
                        <a :href="'sms:' + cleanPhone(coordinator.phone) + '?body=' + encodeURIComponent('Hi ' + coordinator.name + ', GKE Driver update for ' + activeSchool.name + ' (ID ' + activeSchool.school_id + '): ')"
                           class="px-2.5 py-1.5 bg-royal-600 hover:bg-royal-700 text-white rounded-lg text-[10px] font-bold flex items-center gap-1">
                            <i data-lucide="message-square" class="w-3 h-3"></i><span>SMS</span>
                        </a>
                    </div>
                </div>

                <div class="p-2.5 rounded-lg border flex items-center justify-between gap-2"
                     :class="isDark ? 'bg-slate-900 border-slate-800' : 'bg-emerald-50/60 border-emerald-100'">
                    <div class="min-w-0">
                        <div class="text-[10px] font-bold uppercase text-emerald-700 dark:text-emerald-400">Active School Custodian</div>
                        <div class="text-xs font-bold truncate" x-text="activeSchool.contact_person || 'School Property Custodian'"></div>
                        <div class="text-[10px] font-mono opacity-75" x-text="activeSchool.contact_number || '0917-474-6258'"></div>
                    </div>
                    <div class="flex items-center gap-1.5 flex-shrink-0">
                        <a :href="'tel:' + cleanPhone(activeSchool.contact_number || '09174746258')" class="px-2.5 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg text-[10px] font-bold flex items-center gap-1">
                            <i data-lucide="phone" class="w-3 h-3"></i><span>Call</span>
                        </a>
                        <a :href="'sms:' + cleanPhone(activeSchool.contact_number || '09174746258') + '?body=' + encodeURIComponent('Good day! GKE Trucking delivery for ' + activeSchool.name + ' (DepEd ID: ' + activeSchool.school_id + ') is arriving.')"
                           class="px-2.5 py-1.5 bg-blue-600 hover:bg-blue-700 text-white rounded-lg text-[10px] font-bold flex items-center gap-1">
                            <i data-lucide="message-square" class="w-3 h-3"></i><span>SMS</span>
                        </a>
                    </div>
                </div>
            </div>

            <!-- 3. OSRM ROAD-SNAPPED MULTI-STOP SCHOOL ROUTE MAP (Status Color-Coded Pins) -->
            <div class="rounded-xl overflow-hidden border shadow-sm transition-colors"
                 :class="isDark ? 'bg-slate-950 border-slate-800' : 'bg-slate-50 border-slate-200'">
                <div class="p-3 border-b flex items-center justify-between text-xs"
                     :class="isDark ? 'border-slate-800 bg-slate-900/60' : 'border-slate-200 bg-white'">
                    <div class="flex items-center gap-1.5 font-bold" :class="isDark ? 'text-white' : 'text-slate-800'">
                        <i data-lucide="route" class="w-4 h-4 text-royal-600"></i>
                        <span>OSRM Road Route</span>
                    </div>
                    <span class="text-[10px] font-bold px-2 py-0.5 rounded"
                          :class="routingMode === 'osrm' ? 'text-emerald-700 bg-emerald-100' : 'text-amber-800 bg-amber-100'"
                          x-text="(routingMode === 'osrm' ? 'Road-Snapped • ' : 'Offline Line • ') + routeDistanceKm + ' km'"></span>
                </div>

                <div id="driverRouteMap" class="w-full h-48 bg-slate-200 z-10"></div>

                <!-- Color-Coded Stops Selector with Project/Contract Badges -->
                <div class="p-2.5 flex gap-2 overflow-x-auto text-xs">
                    <template x-for="(stop, idx) in stops" :key="stop.school_id + '-' + idx">
                        <button @click="setActiveStop(stop, idx)"
                                class="px-2.5 py-1.5 rounded-lg border font-semibold flex-shrink-0 transition text-left flex items-center gap-2"
                                :class="activeSchool.school_id === stop.school_id && Number(activeSchool.id) === Number(stop.school_db_id || stop.id)
                                    ? 'bg-royal-600 text-white border-blue-500 shadow-xs'
                                    : (isDark ? 'bg-slate-900 text-slate-300 border-slate-800' : 'bg-white text-slate-700 border-slate-200')">
                            <span class="w-5 h-5 rounded-full text-white text-center font-black text-[10px] leading-5 flex-shrink-0"
                                  :style="'background:' + statusHex(stop.stop_status || stop.delivery_status)"
                                  x-text="idx + 1"></span>
                            <div class="min-w-0">
                                <div class="flex items-center gap-1">
                                    <span class="px-1.5 py-0.2 rounded text-[9px] font-black uppercase tracking-wide"
                                          :class="projectBadgeClass(stop.project_code)"
                                          x-text="stop.project_code || 'SME2'"></span>
                                    <span class="font-mono text-[9px] opacity-80" x-text="stop.school_id"></span>
                                </div>
                                <div class="truncate max-w-[140px] text-[11px] font-bold leading-tight mt-0.5" x-text="stop.school_name"></div>
                            </div>
                        </button>
                    </template>
                </div>
            </div>

            <!-- 4. ACTIVE DESTINATION SCHOOL DETAILS & NAVIGATION -->
            <div class="rounded-xl p-4 border shadow-sm transition-colors space-y-3"
                 :class="isDark ? 'bg-slate-950 border-slate-800' : 'bg-white border-slate-200'">
                <div class="flex items-start justify-between gap-2">
                    <div>
                        <div class="flex flex-wrap items-center gap-1.5">
                            <span class="px-2 py-0.5 text-[10px] font-black uppercase tracking-wider rounded border"
                                  :class="projectBadgeClass(activeSchool.projectCode)"
                                  x-text="activeSchool.projectCode + ' • ' + activeSchool.projectName"></span>
                            <span class="px-2 py-0.5 text-[10px] font-black uppercase tracking-wider text-royal-700 bg-royal-100 rounded">
                                ID: <span x-text="activeSchool.school_id"></span>
                            </span>
                        </div>
                        <h2 class="text-sm font-bold mt-1.5 leading-snug" :class="isDark ? 'text-white' : 'text-slate-900'" x-text="activeSchool.name"></h2>
                        <p class="text-xs" :class="isDark ? 'text-slate-400' : 'text-slate-500'" x-text="activeSchool.address"></p>
                    </div>
                    <span class="px-2 py-0.5 text-[10px] font-bold rounded-full text-white flex-shrink-0"
                          :style="'background:' + statusHex(activeStopStatus)"
                          x-text="normalizeStatus(activeStopStatus)"></span>
                </div>

                <div class="p-2.5 rounded-lg border text-xs space-y-1"
                     :class="isDark ? 'bg-slate-900 border-slate-800 text-slate-300' : 'bg-slate-50 border-slate-200 text-slate-700'">
                    <div class="flex justify-between gap-2">
                        <span class="opacity-70 flex-shrink-0">Project / Cargo:</span>
                        <span class="font-bold text-indigo-600 dark:text-indigo-300 text-right truncate" x-text="activeSchool.projectName + (activeSchool.cargoType ? ' (' + activeSchool.cargoType + ')' : '')"></span>
                    </div>
                    <div class="flex justify-between gap-2">
                        <span class="opacity-70 flex-shrink-0">Contract No:</span>
                        <span class="font-mono font-bold text-[11px] text-right truncate" x-text="activeSchool.contractNo"></span>
                    </div>
                    <div class="flex justify-between gap-2">
                        <span class="opacity-70 flex-shrink-0">Assigned Lots:</span>
                        <span class="font-bold text-royal-600 text-right" x-text="activeSchool.lotNo + ' (' + activeSchool.cartons + ' ctns)'"></span>
                    </div>
                    <div x-show="activeSchool.lotAllocations && Object.keys(activeSchool.lotAllocations).length > 0"
                         class="flex flex-wrap justify-end gap-1 pt-0.5">
                        <template x-for="[lKey, lQty] in Object.entries(activeSchool.lotAllocations || {})" :key="lKey">
                            <span class="px-1.5 py-0.5 rounded bg-royal-100 text-royal-800 dark:bg-blue-900/60 dark:text-blue-200 font-mono font-bold text-[10px]"
                                  x-text="lKey + ': ' + lQty + ' ctns'"></span>
                        </template>
                    </div>
                    <div class="flex justify-between gap-2">
                        <span class="opacity-70 flex-shrink-0">GPS Coordinates:</span>
                        <span class="font-mono text-royal-700 font-bold" x-text="Number(activeSchool.lat).toFixed(5) + ', ' + Number(activeSchool.lng).toFixed(5)"></span>
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-2">
                    <a :href="'https://www.openstreetmap.org/directions?engine=fossgis_osrm_car&route=' + activeSchool.lat + '%2C' + activeSchool.lng" target="_blank"
                       class="py-2.5 px-3 bg-royal-700 hover:bg-royal-800 text-white rounded-lg font-bold text-xs flex items-center justify-center gap-1.5 shadow-sm transition">
                        <i data-lucide="navigation" class="w-3.5 h-3.5"></i><span>OSM Navigation</span>
                    </a>
                    <button type="button" @click="openDeviceMaps(activeSchool.lat, activeSchool.lng, activeSchool.name)"
                            class="py-2.5 px-3 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg font-bold text-xs flex items-center justify-center gap-1.5 shadow-sm transition">
                        <i data-lucide="map-pin" class="w-3.5 h-3.5"></i><span>Device Maps</span>
                    </button>
                </div>
            </div>

            <!-- 5. TWO-SECTION CAPTURE (SECTION A: 4 DELIVERY PHOTOS + SECTION B: 3 SIGNATORY IDS) -->
            <div class="rounded-xl p-4 border shadow-sm transition-colors space-y-4"
                 :class="isDark ? 'bg-slate-950 border-slate-800' : 'bg-white border-slate-200'">
                <div class="flex border-b text-xs font-bold" :class="isDark ? 'border-slate-800' : 'border-slate-200'">
                    <button @click="currentSection = 'A'"
                            class="flex-1 py-2 text-center border-b-2 transition"
                            :class="currentSection === 'A' ? 'border-royal-600 text-royal-600' : (isDark ? 'text-slate-400 border-transparent' : 'text-slate-500 border-transparent')">
                        Section A: Delivery (<span x-text="deliverySlots.filter(s => s.photoData).length"></span>/4)
                    </button>
                    <button @click="currentSection = 'B'"
                            class="flex-1 py-2 text-center border-b-2 transition"
                            :class="currentSection === 'B' ? 'border-royal-600 text-royal-600' : (isDark ? 'text-slate-400 border-transparent' : 'text-slate-500 border-transparent')">
                        Section B: Signatory IDs (<span x-text="idSlots.filter(s => s.photoData).length"></span>/3)
                    </button>
                </div>

                <div x-show="currentSection === 'A'" class="grid grid-cols-2 gap-2 text-xs">
                    <template x-for="slot in deliverySlots" :key="slot.code">
                        <button @click="selectSlot(slot)"
                                class="p-2.5 rounded-lg border text-left transition flex flex-col justify-between"
                                :class="selectedSlot.code === slot.code
                                    ? 'bg-royal-600 text-white border-blue-400 shadow-xs'
                                    : (slot.photoData ? 'bg-emerald-50 border-emerald-400 text-emerald-800' : (isDark ? 'bg-slate-900 border-slate-800 text-slate-400' : 'bg-slate-50 border-slate-200 text-slate-700'))">
                            <div class="flex justify-between items-center mb-1">
                                <span class="font-bold text-[10px]" x-text="slot.code"></span>
                                <span x-show="slot.photoData" class="text-[10px] font-black text-emerald-500">✓</span>
                            </div>
                            <span class="text-[11px] font-semibold leading-tight" x-text="slot.label"></span>
                        </button>
                    </template>
                </div>

                <div x-show="currentSection === 'B'" class="space-y-2 text-xs">
                    <p class="text-[11px]" :class="isDark ? 'text-slate-400' : 'text-slate-600'">
                        Capture actual physical Signatory/Inspector IDs (PRC ID, UMID, DepEd ID) for Page 2 of the DepEd Collage.
                    </p>
                    <template x-for="slot in idSlots" :key="slot.code">
                        <button @click="selectSlot(slot)"
                                class="w-full p-2.5 rounded-lg border text-left transition flex items-center justify-between"
                                :class="selectedSlot.code === slot.code
                                    ? 'bg-royal-600 text-white border-blue-400 shadow-xs'
                                    : (slot.photoData ? 'bg-emerald-50 border-emerald-400 text-emerald-800' : (isDark ? 'bg-slate-900 border-slate-800 text-slate-400' : 'bg-slate-50 border-slate-200 text-slate-700'))">
                            <div>
                                <span class="font-bold text-[10px] uppercase block" x-text="slot.code"></span>
                                <span class="text-xs font-semibold" x-text="slot.label"></span>
                            </div>
                            <span x-show="slot.photoData" class="text-xs font-black text-emerald-500">✓</span>
                        </button>
                    </template>
                </div>

                <!-- Camera Viewport -->
                <div class="rounded-xl overflow-hidden border relative" :class="isDark ? 'bg-black border-slate-800' : 'bg-slate-900 border-slate-300'">
                    <div class="p-2 bg-slate-900/90 text-white text-xs border-b border-slate-800 font-bold text-blue-200"
                         x-text="selectedSlot.code + ': ' + selectedSlot.label"></div>
                    <canvas id="watermarkCanvas" class="hidden"></canvas>
                    <div class="aspect-[4/3] relative flex items-center justify-center bg-black">
                        <template x-if="!selectedSlot.photoData">
                            <div class="text-center p-4 text-slate-400 space-y-1">
                                <i data-lucide="camera" class="w-8 h-8 mx-auto text-slate-500"></i>
                                <p class="text-xs font-semibold">Tap below to capture photo</p>
                                <p class="text-[10px] text-slate-500">Auto-burns GKE Emblem, Mini OSM Pin &amp; GPS metadata</p>
                            </div>
                        </template>
                        <template x-if="selectedSlot.photoData">
                            <img :src="selectedSlot.photoData" class="w-full h-full object-cover" />
                        </template>
                    </div>
                    <div class="p-3 bg-slate-950">
                        <label class="w-full py-2.5 px-4 bg-royal-600 hover:bg-royal-500 text-white font-bold text-xs rounded-lg flex items-center justify-center gap-2 cursor-pointer shadow-md transition">
                            <i data-lucide="camera" class="w-4 h-4"></i>
                            <span x-text="selectedSlot.photoData ? 'Re-take Photo' : 'Capture & Burn Watermark'"></span>
                            <input type="file" accept="image/*" capture="environment" @change="processCapturedPhoto($event)" class="hidden" />
                        </label>
                    </div>
                </div>
            </div>

            <!-- 6. COMPLETE STOP & SYNC PHOTOS -->
            <button @click="completeDelivery()" :disabled="syncing"
                    class="w-full py-3.5 bg-gradient-to-r from-royal-700 to-indigo-600 hover:from-royal-600 hover:to-indigo-500 text-white font-black text-sm rounded-xl shadow-lg flex items-center justify-center gap-2 transition">
                <i data-lucide="check-circle" class="w-5 h-5"></i>
                <span x-text="syncing ? 'Syncing POD Photos to GKE Server...' : ('Complete Stop ' + (activeStopIndex + 1) + ' & Sync POD Photos')"></span>
            </button>
        </main>

        <!-- IN-APP TWO-TAB OPERATIONS CHAT DRAWER (Direct to Coordinator + Regional Team GC) -->
        <div x-show="chatOpen" x-cloak class="absolute inset-0 z-50 flex flex-col justify-end bg-slate-950/60 backdrop-blur-xs">
            <div class="bg-white dark:bg-slate-900 rounded-t-2xl shadow-2xl h-[82%] flex flex-col border-t border-slate-200 dark:border-slate-700">
                <div class="px-4 py-3 bg-royal-950 text-white rounded-t-2xl flex items-center justify-between">
                    <div class="flex items-center gap-2 min-w-0">
                        <i data-lucide="messages-square" class="w-5 h-5 text-emerald-400 flex-shrink-0"></i>
                        <div class="min-w-0">
                            <h3 class="text-xs font-black truncate">Operations Chat</h3>
                            <p class="text-[10px] text-blue-200 truncate"
                               x-text="driverChatTab === 'direct'
                                   ? ('Direct DM • ' + (driverCoordChannel?.name || coordinator.name) + (driverCoordChannel?.is_online ? ' (Online)' : ''))
                                   : ((driverRegionGc?.region || authUser?.assigned_region || 'Region') + ' Team Group Chat')"></p>
                        </div>
                    </div>
                    <button @click="chatOpen = false" class="p-1 text-blue-200 hover:text-white"><i data-lucide="x" class="w-5 h-5"></i></button>
                </div>

                <!-- Two Clean Driver Tabs: Direct to Coordinator | [Region] Team GC -->
                <div class="p-2 bg-slate-100 dark:bg-slate-950 border-b border-slate-200 dark:border-slate-800 grid grid-cols-2 gap-1.5 text-[11px] font-bold">
                    <button type="button" @click="switchDriverChatTab('direct')"
                            class="py-2 px-2.5 rounded-xl flex items-center justify-center gap-1.5 transition"
                            :class="driverChatTab === 'direct'
                                ? 'bg-royal-700 text-white shadow-xs'
                                : 'bg-white dark:bg-slate-900 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-800'">
                        <span class="w-2 h-2 rounded-full flex-shrink-0"
                              :class="driverCoordChannel?.is_online ? 'bg-emerald-400' : 'bg-slate-400'"></span>
                        <span class="truncate">Direct to Coordinator</span>
                        <span x-show="(driverCoordChannel?.unread_count || 0) > 0"
                              class="px-1.5 rounded-full text-[9px] font-black bg-rose-500 text-white"
                              x-text="driverCoordChannel.unread_count"></span>
                    </button>

                    <button type="button" @click="switchDriverChatTab('region_gc')"
                            class="py-2 px-2.5 rounded-xl flex items-center justify-center gap-1.5 transition"
                            :class="driverChatTab === 'region_gc'
                                ? 'bg-royal-700 text-white shadow-xs'
                                : 'bg-white dark:bg-slate-900 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-800'">
                        <span class="font-black text-sky-400">#</span>
                        <span class="truncate" x-text="(driverRegionGc?.region || authUser?.assigned_region || 'Regional') + ' Team GC'"></span>
                        <span x-show="(driverRegionGc?.unread_count || 0) > 0"
                              class="px-1.5 rounded-full text-[9px] font-black bg-rose-500 text-white"
                              x-text="driverRegionGc.unread_count"></span>
                    </button>
                </div>

                <div id="driverChatFeed" class="flex-1 p-3.5 overflow-y-auto space-y-2.5 bg-slate-50 dark:bg-slate-950">
                    <template x-if="chatMessages.length === 0">
                        <div class="text-center py-8 text-xs text-slate-400">
                            <p class="font-bold" x-text="driverChatTab === 'direct' ? 'Direct 1-on-1 chat with your Region Coordinator' : 'Regional Team Group Chat (Drivers & Coordinator)'"></p>
                            <p class="text-[10px] mt-1">Send an update or tap a quick status chip below.</p>
                        </div>
                    </template>
                    <template x-for="m in chatMessages" :key="m.id">
                        <div class="flex flex-col" :class="Number(m.sender_id) === Number(authUser?.id) ? 'items-end' : 'items-start'">
                            <div class="flex items-center gap-1 px-1 mb-0.5">
                                <span class="text-[9px] font-bold text-slate-500 dark:text-slate-400" x-text="m.sender_name"></span>
                                <span class="px-1 py-0.2 rounded text-[8px] font-black uppercase bg-indigo-100 text-indigo-800 dark:bg-indigo-900/60 dark:text-indigo-200"
                                      x-text="m.role_badge || m.sender_role"></span>
                                <span class="text-[9px] text-slate-400 font-mono" x-text="formatChatTime(m.created_at)"></span>
                            </div>
                            <div class="max-w-[85%] px-3 py-2 rounded-2xl text-xs shadow-xs break-words"
                                 :class="Number(m.sender_id) === Number(authUser?.id)
                                     ? 'bg-royal-600 text-white rounded-br-sm'
                                     : 'bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-800 dark:text-slate-100 rounded-bl-sm'">
                                <p x-text="m.message"></p>
                            </div>
                        </div>
                    </template>
                </div>

                <div class="px-3 py-1.5 bg-slate-100 dark:bg-slate-900 border-t border-slate-200 dark:border-slate-800 flex gap-1.5 overflow-x-auto text-[10px]">
                    <button @click="sendQuickChat('Arrived at [School #' + activeSchool.school_id + ': ' + activeSchool.name + '] (' + activeSchool.projectCode + '), unloading now.')" class="px-2 py-1 bg-white dark:bg-slate-800 border border-slate-300 dark:border-slate-700 rounded-full font-bold whitespace-nowrap">📍 Arrived</button>
                    <button @click="sendQuickChat('All 4 POD photos & 3 IDs uploaded for [School #' + activeSchool.school_id + ': ' + activeSchool.name + '].')" class="px-2 py-1 bg-white dark:bg-slate-800 border border-slate-300 dark:border-slate-700 rounded-full font-bold whitespace-nowrap">📸 POD Done</button>
                    <button @click="sendQuickChat('En route to next school stop now.')" class="px-2 py-1 bg-white dark:bg-slate-800 border border-slate-300 dark:border-slate-700 rounded-full font-bold whitespace-nowrap">🚚 En Route</button>
                </div>

                <form @submit.prevent="sendChatMessage()" class="p-3 bg-white dark:bg-slate-900 border-t border-slate-200 dark:border-slate-800 flex items-center gap-2">
                    <input type="text" x-model="newChatText"
                           :placeholder="driverChatTab === 'direct' ? ('Message ' + (driverCoordChannel?.name || coordinator.name) + '...') : ('Message ' + (driverRegionGc?.region || 'Regional') + ' Team GC...')"
                           class="flex-1 px-3 py-2 text-xs bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl focus:outline-none focus:ring-2 focus:ring-royal-500">
                    <button type="submit" :disabled="!newChatText.trim() || !activeDriverChannelId" class="px-3.5 py-2 bg-royal-600 hover:bg-royal-700 text-white rounded-xl text-xs font-bold disabled:opacity-40">Send</button>
                </form>
            </div>
        </div>
    </div>

    <script>
        function driverApp() {
            return {
                authUser: window.__GKE_USER__ || null,
                isDark: localStorage.getItem('gke_driver_theme') === 'dark',
                isOnline: navigator.onLine,
                currentSection: 'A',
                offlineQueue: JSON.parse(localStorage.getItem('gke_driver_queue') || '[]'),
                syncing: false,
                routingMode: 'osrm',
                routeDistanceKm: '0.0',

                coordinator: { name: 'Steph (Region XII Coordinator)', phone: '0917-339-1108' },
                chatOpen: false,
                driverChatTab: 'direct', // 'direct' | 'region_gc'
                driverCoordChannel: null,
                driverRegionGc: null,
                chatTotalUnread: 0,
                chatMessages: [],
                newChatText: '',

                stops: [],
                activeStopIndex: 0,
                activeSchool: {
                    id: 1, school_id: '130774', name: 'New Buenavista Elementary School',
                    projectId: 1, projectCode: 'SME2', projectName: 'SME 2 - Science & Math Equipment',
                    cargoType: 'Science & Math Equipment',
                    address: 'Barangay Buenavista, Surallah, South Cotabato',
                    municipality: 'Surallah', province: 'South Cotabato', region: 'Region XII',
                    altitude: '309.0msnm', contractNo: '2025-BLR4(001)-BVI-CB002-C171, C173 & C174',
                    lotNo: 'LOT NO. 2, 9 & 11', lotAllocations: {}, cartons: 27, consignor: "METRO MOBILIA CORPORATION'S",
                    truckPlate: 'LAU 3764', contact_person: 'Berlyn C. Malones',
                    contact_position: 'Teacher V / School Head', contact_number: '0917-474-6258',
                    lat: 6.375812, lng: 124.743120
                },
                deliverySlots: [
                    { code: 'DEL-1', label: 'School Gate & Signage with Delivery Truck', photoData: null },
                    { code: 'DEL-2', label: 'Unloading & Cargo Boxes with School ID Whiteboard', photoData: null },
                    { code: 'DEL-3', label: 'Equipment Staging & Count Inside Room', photoData: null },
                    { code: 'DEL-4', label: 'School Head / Custodian Wet-Ink Signing of IAR', photoData: null }
                ],
                idSlots: [
                    { code: 'ID-1', label: 'Inspector 1 Official ID (PRC Teacher ID)', photoData: null },
                    { code: 'ID-2', label: 'Inspector 2 Official ID (Philippines UMID)', photoData: null },
                    { code: 'ID-3', label: 'Property Custodian Official ID (DepEd ID)', photoData: null }
                ],
                selectedSlot: null,
                map: null,
                routeLayer: null,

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
                projectBadgeClass(code) {
                    const c = String(code || '').toUpperCase();
                    if (c.includes('MEXICO')) return 'bg-emerald-100 text-emerald-800 border-emerald-300';
                    if (c.includes('TEXTBOOK') || c.includes('TXB')) return 'bg-amber-100 text-amber-900 border-amber-300';
                    if (c.includes('SME')) return 'bg-indigo-100 text-indigo-800 border-indigo-300';
                    return 'bg-purple-100 text-purple-800 border-purple-300';
                },

                get completedStopsCount() {
                    return this.stops.filter(s => this.normalizeStatus(s.stop_status || s.delivery_status) === 'Done').length;
                },
                get remainingStopsCount() { return Math.max(0, this.stops.length - this.completedStopsCount); },
                get totalShiftCartons() { return this.stops.reduce((sum, s) => sum + Number(s.total_cartons || 27), 0); },
                get cartonsDeliveredCount() {
                    return this.stops.filter(s => this.normalizeStatus(s.stop_status || s.delivery_status) === 'Done')
                        .reduce((sum, s) => sum + Number(s.total_cartons || 27), 0);
                },
                get shiftPct() { return this.stops.length === 0 ? 0 : Math.round((this.completedStopsCount / this.stops.length) * 100); },
                get activeStopStatus() {
                    const st = this.stops[this.activeStopIndex];
                    return st ? (st.stop_status || st.delivery_status || 'Pending') : 'Pending';
                },
                get activeDriverChannelId() {
                    if (this.driverChatTab === 'direct') return this.driverCoordChannel?.channel_id || null;
                    return this.driverRegionGc?.id || null;
                },

                async init() {
                    this.selectedSlot = this.deliverySlots[0];
                    window.addEventListener('online', () => { this.isOnline = true; this.drawRouteMap(); });
                    window.addEventListener('offline', () => { this.isOnline = false; });

                    await this.loadActiveRoute();
                    await this.sendChatHeartbeat();
                    await this.loadDriverChatBootstrap();

                    // 20-second online presence heartbeat so driver shows "Active Now" in Admin Portal
                    setInterval(() => this.sendChatHeartbeat(), 20000);
                    // 3-second real-time poll for messages & unread badges
                    setInterval(async () => {
                        await this.loadDriverChatBootstrap();
                        if (this.chatOpen) await this.loadChatMessages(false);
                    }, 3000);

                    this.$nextTick(() => { this.initMap(); lucide.createIcons(); });
                },

                cleanPhone(num) { return String(num || '').replace(/[^+\d]/g, ''); },

                async loadActiveRoute() {
                    try {
                        const drvParam = this.authUser?.role === 'Field Driver' ? `?driver_id=${this.authUser.id}` : '';
                        const res = await fetch('/api/v1/routes/active' + drvParam);
                        if (res.ok) {
                            const data = await res.json();
                            if (data.coordinator) this.coordinator = data.coordinator;
                            if (data.stops && data.stops.length > 0) {
                                this.stops = data.stops;
                                this.setActiveStop(this.stops[0], 0);
                                return;
                            }
                        }
                    } catch (_) {}
                },

                setActiveStop(stop, idx) {
                    this.activeStopIndex = idx;
                    this.activeSchool = {
                        id: stop.school_db_id || stop.id,
                        school_id: stop.school_id,
                        name: stop.school_name,
                        projectId: stop.project_id || 1,
                        projectCode: stop.project_code || 'SME2',
                        projectName: stop.project_name || 'SME 2 - Science & Math Equipment',
                        cargoType: stop.project_cargo_type || '',
                        address: stop.complete_address || `${stop.municipality}, ${stop.division}`,
                        municipality: stop.municipality || 'Surallah',
                        province: stop.division || 'South Cotabato',
                        region: stop.region || 'Region XII',
                        altitude: (stop.altitude_m || 309.0) + 'msnm',
                        contractNo: stop.contract_no || stop.project_contract_no || '',
                        lotNo: stop.assigned_lots_label || stop.lot_no || 'NO LOTS ASSIGNED',
                        lotAllocations: (stop.lot_allocations && typeof stop.lot_allocations === 'object') ? stop.lot_allocations : {},
                        cartons: Number(stop.total_cartons || 0),
                        consignor: stop.project_client || "METRO MOBILIA CORPORATION'S",
                        truckPlate: this.authUser?.truck_plate || 'LAU 3764',
                        contact_person: stop.received_by || stop.contact_person || 'School Property Custodian',
                        contact_position: stop.received_position || stop.contact_position || 'Property Custodian',
                        contact_number: stop.received_contact || stop.contact_number || '0917-474-6258',
                        lat: Number(stop.latitude),
                        lng: Number(stop.longitude)
                    };
                    if (this.map) this.map.panTo([this.activeSchool.lat, this.activeSchool.lng]);
                },

                initMap() {
                    this.map = L.map('driverRouteMap', { zoomControl: false }).setView([this.activeSchool.lat, this.activeSchool.lng], 10);
                    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19 }).addTo(this.map);
                    this.routeLayer = L.layerGroup().addTo(this.map);
                    this.drawRouteMap();
                },

                async drawRouteMap() {
                    if (!this.map || !this.routeLayer || this.stops.length === 0) return;
                    this.routeLayer.clearLayers();
                    const points = [];
                    this.stops.forEach((s, i) => {
                        const lat = Number(s.latitude), lng = Number(s.longitude);
                        const color = this.statusHex(s.stop_status || s.delivery_status);
                        const stLabel = this.normalizeStatus(s.stop_status || s.delivery_status);
                        points.push([lat, lng]);
                        const icon = L.divIcon({
                            className: 'p-pin',
                            html: `<div style="background:${color};color:white;width:26px;height:26px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-weight:900;font-size:11px;border:2px solid white;box-shadow:0 2px 6px rgba(0,0,0,0.5);">${i + 1}</div>`,
                            iconSize: [26, 26],
                            iconAnchor: [13, 13]
                        });
                        L.marker([lat, lng], { icon }).addTo(this.routeLayer)
                            .bindPopup(`<b>[${s.project_code || 'SME2'}] Stop ${i + 1}:</b> ${s.school_name}<br>ID: ${s.school_id} • ${s.contract_no || s.project_contract_no || ''}<br>Status: <strong style="color:${color}">${stLabel}</strong>`);
                    });

                    if (points.length < 2) { this.map.setView(points[0], 13); return; }

                    const coordStr = this.stops.map(s => `${Number(s.longitude)},${Number(s.latitude)}`).join(';');
                    let osrmOk = false;
                    if (this.isOnline) {
                        try {
                            const ctrl = new AbortController();
                            const t = setTimeout(() => ctrl.abort(), 7000);
                            const resp = await fetch(`https://router.project-osrm.org/route/v1/driving/${coordStr}?overview=full&geometries=geojson`, { signal: ctrl.signal });
                            clearTimeout(t);
                            if (resp.ok) {
                                const data = await resp.json();
                                if (data.code === 'Ok' && data.routes?.[0]?.geometry) {
                                    L.geoJSON(data.routes[0].geometry, { style: { color: '#ffffff', weight: 7, opacity: 0.9 } }).addTo(this.routeLayer);
                                    const road = L.geoJSON(data.routes[0].geometry, { style: { color: '#2563eb', weight: 4, opacity: 0.95 } }).addTo(this.routeLayer);
                                    this.routeDistanceKm = (data.routes[0].distance / 1000).toFixed(1);
                                    this.routingMode = 'osrm';
                                    this.map.fitBounds(road.getBounds(), { padding: [24, 24] });
                                    osrmOk = true;
                                }
                            }
                        } catch (_) {}
                    }
                    if (!osrmOk) {
                        this.routingMode = 'fallback';
                        const line = L.polyline(points, { color: '#d97706', weight: 4, opacity: 0.85, dashArray: '6, 6' }).addTo(this.routeLayer);
                        let km = 0;
                        for (let i = 1; i < points.length; i++) km += this.map.distance(points[i - 1], points[i]) / 1000;
                        this.routeDistanceKm = km.toFixed(1);
                        this.map.fitBounds(line.getBounds(), { padding: [24, 24] });
                    }
                },

                toggleTheme() {
                    this.isDark = !this.isDark;
                    localStorage.setItem('gke_driver_theme', this.isDark ? 'dark' : 'light');
                    this.$nextTick(() => lucide.createIcons());
                },
                toggleOffline() { this.isOnline = !this.isOnline; if (this.isOnline) this.drawRouteMap(); },
                selectSlot(slot) { this.selectedSlot = slot; },

                formatChatTime(iso) {
                    if (!iso) return '';
                    const d = new Date(iso);
                    return Number.isNaN(d.getTime()) ? String(iso).slice(11, 16) : d.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
                },
                async sendChatHeartbeat() {
                    if (!this.isOnline) return;
                    try { await fetch('/api/chat/heartbeat', { method: 'POST' }); } catch (_) {}
                },
                async loadDriverChatBootstrap() {
                    if (!this.isOnline) return;
                    try {
                        const res = await fetch('/api/chat/channels');
                        if (!res.ok) return;
                        const data = await res.json();
                        this.driverCoordChannel = data.driver_coordinator || null;
                        this.driverRegionGc = data.driver_region_gc || null;
                        this.chatTotalUnread = Number(data.total_unread || 0);
                        if (this.driverCoordChannel) {
                            this.coordinator = {
                                name: this.driverCoordChannel.name,
                                phone: this.driverCoordChannel.phone || this.coordinator.phone
                            };
                        }
                    } catch (_) {}
                },
                async openChat() {
                    this.chatOpen = true;
                    await this.loadDriverChatBootstrap();
                    await this.loadChatMessages(true);
                    this.$nextTick(() => lucide.createIcons());
                },
                async switchDriverChatTab(tab) {
                    this.driverChatTab = tab;
                    this.chatMessages = [];
                    await this.loadChatMessages(true);
                    await this.loadDriverChatBootstrap();
                },
                async loadChatMessages(scrollBottom = false) {
                    const chanId = this.activeDriverChannelId;
                    if (!chanId) return;
                    try {
                        const res = await fetch(`/api/chat/channels/${chanId}/messages`);
                        if (res.ok) {
                            this.chatMessages = (await res.json()).messages || [];
                            if (scrollBottom) this.$nextTick(() => { const el = document.getElementById('driverChatFeed'); if (el) el.scrollTop = el.scrollHeight; });
                        }
                    } catch (_) {}
                },
                async sendQuickChat(text) { this.newChatText = text; await this.sendChatMessage(); },
                async sendChatMessage() {
                    const text = this.newChatText.trim();
                    const chanId = this.activeDriverChannelId;
                    if (!text || !chanId) return;
                    this.newChatText = '';
                    const res = await fetch(`/api/chat/channels/${chanId}/messages`, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ message: text })
                    });
                    if (res.ok) {
                        await this.loadChatMessages(true);
                        await this.loadDriverChatBootstrap();
                    }
                },

                processCapturedPhoto(event) {
                    const file = event.target.files[0];
                    if (!file) return;
                    const reader = new FileReader();
                    reader.onload = (e) => {
                        const img = new Image();
                        img.onload = () => {
                            const canvas = document.getElementById('watermarkCanvas');
                            const ctx = canvas.getContext('2d');
                            canvas.width = 1200;
                            canvas.height = 900;
                            ctx.drawImage(img, 0, 0, canvas.width, canvas.height);

                            if (this.currentSection === 'A') {
                                const ex = canvas.width - 95, ey = 95;
                                ctx.save();
                                ctx.beginPath(); ctx.arc(ex, ey, 58, 0, Math.PI * 2);
                                ctx.fillStyle = '#0e265c'; ctx.fill(); ctx.lineWidth = 4; ctx.strokeStyle = '#ffffff'; ctx.stroke();
                                ctx.fillStyle = '#ffffff'; ctx.textAlign = 'center'; ctx.font = 'bold 20px sans-serif';
                                ctx.fillText('GKE', ex, ey - 6); ctx.font = 'bold 9px sans-serif'; ctx.fillStyle = '#93c5fd';
                                ctx.fillText('TRUCKING SERVICES', ex, ey + 12); ctx.restore();

                                const mx = 25, my = canvas.height - 135;
                                ctx.save();
                                ctx.fillStyle = 'rgba(255,255,255,0.94)'; ctx.fillRect(mx, my, 160, 110);
                                ctx.strokeStyle = '#0e265c'; ctx.lineWidth = 3; ctx.strokeRect(mx, my, 160, 110);
                                ctx.fillStyle = '#bfdbfe'; ctx.fillRect(mx + 6, my + 6, 148, 80);
                                ctx.fillStyle = '#ef4444'; ctx.beginPath(); ctx.arc(mx + 80, my + 46, 8, 0, Math.PI * 2); ctx.fill();
                                ctx.fillStyle = '#0e265c'; ctx.font = 'bold 10px sans-serif'; ctx.textAlign = 'center';
                                ctx.fillText(`${this.activeSchool.lat.toFixed(4)}, ${this.activeSchool.lng.toFixed(4)}`, mx + 80, my + 102); ctx.restore();

                                ctx.save();
                                ctx.textAlign = 'right';
                                const nowStr = new Date().toLocaleString('en-US', { month: '2-digit', day: '2-digit', year: '2-digit', hour: 'numeric', minute: '2-digit' });
                                const lines = [
                                    `[${this.activeSchool.projectCode || 'SME2'}] ${this.activeSchool.projectName || ''}`,
                                    nowStr,
                                    `${this.activeSchool.municipality}, ${this.activeSchool.province}`,
                                    this.activeSchool.region,
                                    'Altitude:' + this.activeSchool.altitude,
                                    `${this.activeSchool.truckPlate} • ${this.activeSchool.contractNo}`
                                ];
                                ctx.font = 'bold 21px sans-serif';
                                let y = canvas.height - 175;
                                lines.forEach(line => {
                                    ctx.strokeStyle = 'rgba(0,0,0,0.88)'; ctx.lineWidth = 5; ctx.strokeText(line, canvas.width - 25, y);
                                    ctx.fillStyle = '#ffffff'; ctx.fillText(line, canvas.width - 25, y); y += 26;
                                });
                                ctx.restore();
                            }
                            this.selectedSlot.photoData = canvas.toDataURL('image/jpeg', 0.85);
                        };
                        img.src = e.target.result;
                    };
                    reader.readAsDataURL(file);
                },

                async completeDelivery() {
                    const payload = {
                        school_id: this.activeSchool.school_id,
                        school_db_id: this.activeSchool.id,
                        date_received: new Date().toISOString().slice(0, 10),
                        total_cartons: this.activeSchool.cartons,
                        delivery_photos: this.deliverySlots.filter(s => s.photoData).map(s => ({ code: s.code, label: s.label, dataUrl: s.photoData })),
                        id_photos: this.idSlots.filter(s => s.photoData).map(s => ({ code: s.code, label: s.label, dataUrl: s.photoData }))
                    };

                    if (this.stops[this.activeStopIndex]) {
                        this.stops[this.activeStopIndex].stop_status = 'Done';
                        this.stops[this.activeStopIndex].delivery_status = 'Done';
                        this.drawRouteMap();
                    }

                    if (!this.isOnline) {
                        this.offlineQueue.push(payload);
                        localStorage.setItem('gke_driver_queue', JSON.stringify(this.offlineQueue));
                        alert(`Stop ${this.activeStopIndex + 1} saved to Offline Sync Queue!`);
                        return;
                    }

                    this.syncing = true;
                    try {
                        const res = await fetch('/api/v1/driver/sync', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify(payload)
                        });
                        if (res.ok) {
                            alert(`Stop ${this.activeStopIndex + 1} (${this.activeSchool.name}) completed & ${payload.delivery_photos.length} delivery + ${payload.id_photos.length} ID photos synced to GKE Server!`);
                        } else {
                            this.offlineQueue.push(payload);
                            localStorage.setItem('gke_driver_queue', JSON.stringify(this.offlineQueue));
                        }
                    } catch (_) {
                        this.offlineQueue.push(payload);
                        localStorage.setItem('gke_driver_queue', JSON.stringify(this.offlineQueue));
                    } finally {
                        this.syncing = false;
                    }
                },

                async syncNow() {
                    if (!this.isOnline) return alert('Device is OFFLINE. Reconnect to sync.');
                    this.syncing = true;
                    const remaining = [];
                    for (const item of this.offlineQueue) {
                        try {
                            const res = await fetch('/api/v1/driver/sync', {
                                method: 'POST',
                                headers: { 'Content-Type': 'application/json' },
                                body: JSON.stringify(item)
                            });
                            if (!res.ok) remaining.push(item);
                        } catch (_) { remaining.push(item); }
                    }
                    this.offlineQueue = remaining;
                    localStorage.setItem('gke_driver_queue', JSON.stringify(remaining));
                    this.syncing = false;
                    alert(remaining.length === 0 ? 'All queued deliveries synced to GKE Server!' : `${remaining.length} items still pending.`);
                },

                openDeviceMaps(lat, lng, schoolName) {
                    const latNum = Number(lat);
                    const lngNum = Number(lng);
                    if (!Number.isFinite(latNum) || !Number.isFinite(lngNum)) return;
                    const label = String(schoolName || 'DepEd School').trim();
                    const ua = navigator.userAgent || '';
                    const osmFallbackUrl = `https://www.openstreetmap.org/directions?engine=fossgis_osrm_car&route=%3B${latNum}%2C${lngNum}`;

                    // (1) Android: launch native geo: intent with 800ms OSM fallback if unhandled
                    if (/Android/i.test(ua)) {
                        let handled = false;
                        const markHandled = () => { handled = true; };
                        const onVis = () => { if (document.hidden) handled = true; };
                        document.addEventListener('visibilitychange', onVis, { once: true });
                        window.addEventListener('blur', markHandled, { once: true });

                        window.location.href = `geo:${latNum},${lngNum}?q=${latNum},${lngNum}(${encodeURIComponent(label)})`;

                        setTimeout(() => {
                            document.removeEventListener('visibilitychange', onVis);
                            window.removeEventListener('blur', markHandled);
                            if (!handled && !document.hidden) {
                                window.open(osmFallbackUrl, '_blank', 'noopener,noreferrer');
                            }
                        }, 800);
                        return;
                    }

                    // (2) iOS: open Apple Maps directions
                    if (/iPhone|iPad|iPod/i.test(ua)) {
                        window.open(`https://maps.apple.com/?daddr=${latNum},${lngNum}&q=${encodeURIComponent(label)}`, '_blank', 'noopener,noreferrer');
                        return;
                    }

                    // (3) Desktop browsers: open OSM OSRM directions in a new tab
                    window.open(osmFallbackUrl, '_blank', 'noopener,noreferrer');
                },

                async logout() {
                    await fetch('/api/v1/auth/logout', { method: 'POST' });
                    window.location.href = '/driver/login';
                }
            };
        }
        window.openDeviceMaps = function(lat, lng, schoolName) {
            return driverApp().openDeviceMaps(lat, lng, schoolName);
        };
    </script>
</body>
</html>

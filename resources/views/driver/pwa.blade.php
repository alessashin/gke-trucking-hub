<!DOCTYPE html>
<html lang="en" class="h-full" :class="isDark ? 'dark bg-slate-950 text-slate-100' : 'bg-slate-100 text-slate-900'" x-data="driverApp()" x-init="init()">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <meta name="theme-color" content="#0e265c">
    <link rel="icon" type="image/png" href="/images/cleangkelogo.png">
    <link rel="apple-touch-icon" href="/images/cleangkelogo.png">
    <link rel="manifest" href="/manifest.webmanifest">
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
<body class="h-full overflow-x-hidden font-sans antialiased flex justify-center selection:bg-blue-600 selection:text-white">

    <!-- Mobile Screen Wrapper -->
    <div class="w-full max-w-md flex flex-col h-full overflow-x-hidden border-x shadow-2xl relative transition-colors duration-200"
         :class="isDark ? 'bg-slate-900 border-slate-800' : 'bg-white border-slate-300'">

        <!-- Top Header Status Bar -->
        <header class="p-3 bg-gradient-to-r from-royal-950 via-royal-900 to-indigo-900 text-white flex items-center justify-between border-b border-blue-900 shadow-sm">
            <div class="flex items-center gap-2 min-w-0">
                <div class="w-9 h-9 rounded-full bg-white flex items-center justify-center shadow-sm border border-white/40 flex-shrink-0 overflow-hidden">
                    <img src="/images/cleangkelogo.png" alt="GKE Logo"
                         class="w-full h-full object-cover rounded-full"
                         onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">
                    <span class="hidden w-full h-full rounded-full bg-blue-600 text-white font-black text-[10px] items-center justify-center">GKE</span>
                </div>
                <div class="min-w-0">
                    <h1 class="text-xs font-black tracking-tight leading-tight truncate">GKE Field Driver PWA</h1>
                    <p class="text-[10px] text-blue-200 truncate" x-text="(authUser?.name || 'Ramon Dela Cruz') + ' • ' + (authUser?.truck_plate || 'LAU 3764')"></p>
                </div>
            </div>

            <div class="flex items-center gap-1.5 flex-shrink-0">
                <button type="button" @click="openDelaySheet()"
                        class="px-2 py-1 rounded-lg bg-gradient-to-r from-amber-500 to-rose-600 hover:from-amber-400 hover:to-rose-500 text-white text-[10px] font-black shadow-xs flex items-center gap-1 transition"
                        title="Report Weather or Field Delay">
                    <span>⚠</span>
                    <span>Report Delay</span>
                    <span x-show="pendingDelays.length > 0" x-cloak
                          class="px-1 rounded-full bg-white text-rose-700 text-[9px] font-black"
                          x-text="pendingDelays.length"></span>
                </button>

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
                    <span class="hidden sm:inline">Sign Out</span>
                </button>
            </div>
        </header>

        <!-- Explicit Top GPS Status Strip (Always Visible: Live / Weak / Blocked + 1-Tap Action) -->
        <div class="px-3.5 py-1.5 border-b flex items-center justify-between gap-2 text-[10px] flex-shrink-0 transition-colors"
             :class="gpsQualityTier === 'blocked'
                ? 'bg-rose-950 text-rose-100 border-rose-800'
                : (gpsQualityTier === 'weak'
                    ? 'bg-amber-950/90 text-amber-100 border-amber-800'
                    : 'bg-emerald-950/90 text-emerald-100 border-emerald-800/80')">
            <button type="button" @click="handleGpsPillClick()"
                    class="flex items-center gap-1.5 font-black tracking-wide truncate text-left">
                <span class="w-2 h-2 rounded-full flex-shrink-0"
                      :class="gpsQualityTier === 'live'
                        ? 'bg-emerald-400 animate-pulse'
                        : (gpsQualityTier === 'weak' ? 'bg-amber-400' : 'bg-rose-400 animate-pulse')"></span>
                <span class="truncate" x-text="gpsPillText"></span>
            </button>
            <div class="flex items-center gap-1.5 flex-shrink-0">
                <span x-show="gpsQualityTier === 'live' && Number.isFinite(gpsState.lat)" x-cloak
                      class="hidden sm:inline font-mono text-[9px] opacity-80"
                      x-text="Number(gpsState.lat || 0).toFixed(5) + ', ' + Number(gpsState.lng || 0).toFixed(5)"></span>
                <button type="button"
                        @click="gpsQualityTier === 'blocked' ? openGpsHelpSheet() : refreshDeviceGps()"
                        :disabled="gpsRefreshing"
                        class="px-2 py-0.5 rounded-md font-black text-[9px] border transition disabled:opacity-60"
                        :class="gpsQualityTier === 'blocked'
                            ? 'bg-rose-600 hover:bg-rose-500 text-white border-rose-400/60'
                            : (gpsQualityTier === 'weak'
                                ? 'bg-amber-400 hover:bg-amber-300 text-slate-950 border-amber-300'
                                : 'bg-white/15 hover:bg-white/25 text-white border-white/25')">
                    <span x-text="gpsRefreshing ? 'Locating...' : (gpsQualityTier === 'blocked' ? 'Enable GPS' : '↻ Refresh GPS')"></span>
                </button>
            </div>
        </div>

        <!-- Scrollable Body -->
        <main class="flex-1 overflow-y-auto p-3.5 space-y-4">

            <!-- Non-blocking Mobile Status Toast -->
            <div x-show="statusBanner" x-cloak
                 class="px-3 py-2 rounded-xl border text-[11px] font-bold flex items-center justify-between gap-2 shadow-xs"
                 :class="statusBannerType === 'error'
                     ? 'bg-rose-50 border-rose-300 text-rose-800'
                     : (statusBannerType === 'warn'
                         ? 'bg-amber-50 border-amber-300 text-amber-900'
                         : 'bg-emerald-50 border-emerald-300 text-emerald-900')">
                <span x-text="statusBanner"></span>
                <button type="button" @click="statusBanner = ''" class="text-sm leading-none opacity-70 hover:opacity-100">&times;</button>
            </div>

            <!-- Session-Expired Re-Auth Banner (Preserves all unsynced IndexedDB items safely) -->
            <div x-show="sessionExpired" x-cloak
                 class="p-3 rounded-xl border border-rose-300 bg-rose-50 text-rose-900 text-[11px] font-bold flex items-center justify-between gap-2 shadow-xs">
                <div class="min-w-0">
                    <div>Session expired (401/403) &mdash; sync paused.</div>
                    <div class="text-[10px] font-semibold text-rose-700"
                         x-text="totalPendingSyncCount > 0 ? (totalPendingSyncCount + ' unsynced item(s) safely kept in offline storage.') : 'Sign in again to resume live updates.'"></div>
                </div>
                <a href="/driver/login?next=/driver/pwa"
                   class="px-2.5 py-1.5 rounded-lg bg-rose-600 hover:bg-rose-700 text-white text-[10px] font-black flex-shrink-0">
                    Sign In
                </a>
            </div>

            <!-- Persistent Green Delivery Sync Confirmation Banner (stays visible after sync until dismissed) -->
            <div x-show="syncConfirmationBanner" x-cloak
                 class="p-3.5 rounded-2xl bg-gradient-to-r from-emerald-600 to-teal-600 text-white shadow-md border border-emerald-400/50 flex items-start justify-between gap-2.5">
                <div class="flex items-start gap-2.5 min-w-0">
                    <span class="w-7 h-7 rounded-full bg-white/20 flex items-center justify-center flex-shrink-0 text-sm font-black">✓</span>
                    <div class="min-w-0">
                        <div class="text-xs font-black leading-snug" x-text="syncConfirmationBanner?.headline || ''"></div>
                        <div x-show="syncConfirmationBanner?.subtext"
                             class="text-[10px] text-emerald-100 font-semibold mt-0.5"
                             x-text="syncConfirmationBanner?.subtext || ''"></div>
                    </div>
                </div>
                <button type="button" @click="syncConfirmationBanner = null"
                        class="px-1.5 py-0.5 rounded-lg hover:bg-white/15 text-emerald-100 hover:text-white text-sm font-black leading-none flex-shrink-0"
                        title="Dismiss confirmation">&times;</button>
            </div>

            <!-- 1. MY SHIFT PROGRESS DASHBOARD CARD -->
            <div class="rounded-2xl p-4 bg-gradient-to-br from-royal-900 via-royal-800 to-blue-700 text-white shadow-lg border border-blue-600/40 space-y-3">
                <div class="flex items-center justify-between gap-2">
                    <div class="flex items-center gap-1.5 min-w-0">
                        <i data-lucide="gauge" class="w-4 h-4 text-emerald-300 flex-shrink-0"></i>
                        <h2 class="text-xs font-black uppercase tracking-wider truncate">My Shift Progress</h2>
                    </div>
                    <div class="flex items-center gap-1.5 flex-shrink-0">
                        <button type="button" @click="checkSyncStatus()" :disabled="checkingSync"
                                class="px-2 py-0.5 rounded-full text-[10px] font-black bg-white/15 hover:bg-white/25 border border-white/25 text-white flex items-center gap-1 transition disabled:opacity-60"
                                title="Flush pending offline items and verify server sync status">
                            <svg x-show="checkingSync" x-cloak class="w-3 h-3 animate-spin" viewBox="0 0 24 24" fill="none">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-90" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
                            </svg>
                            <span x-show="!checkingSync" class="text-[11px] leading-none">↻</span>
                            <span x-text="checkingSync ? 'Checking...' : 'Check Sync'"></span>
                        </button>
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-black"
                              :class="totalPendingSyncCount > 0 ? 'bg-amber-400 text-slate-950' : 'bg-emerald-400/25 text-emerald-200 border border-emerald-400/40'"
                              x-text="totalPendingSyncCount > 0 ? (totalPendingSyncCount + ' Pending Sync') : '● Synced Live'"></span>
                    </div>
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
                        <div class="text-lg font-black leading-none" :class="totalPendingSyncCount > 0 ? 'text-amber-300' : 'text-emerald-300'" x-text="totalPendingSyncCount"></div>
                        <div class="text-[10px] text-blue-200 font-semibold mt-1">Sync Queue</div>
                        <div class="mt-0.5 flex items-center justify-center gap-1">
                            <button x-show="totalPendingSyncCount > 0" @click="syncNow()" :disabled="syncing"
                                    class="px-1.5 py-0.5 bg-amber-400 hover:bg-amber-300 text-slate-950 rounded text-[9px] font-black transition">
                                Sync Now
                            </button>
                            <span x-show="totalPendingSyncCount === 0" class="text-[9px] text-emerald-300 font-bold">Up to date</span>
                        </div>
                    </div>
                </div>

                <!-- Instant Feedback Strip from "Check Sync" Verification -->
                <div x-show="lastSyncCheckMessage" x-cloak
                     class="px-2.5 py-1.5 rounded-xl text-[10px] font-bold flex items-center justify-between gap-2 border"
                     :class="lastSyncCheckType === 'error'
                        ? 'bg-rose-500/25 border-rose-300/40 text-rose-100'
                        : (lastSyncCheckType === 'warn'
                            ? 'bg-amber-400/20 border-amber-300/40 text-amber-100'
                            : 'bg-emerald-400/20 border-emerald-300/40 text-emerald-100')">
                    <span x-text="lastSyncCheckMessage"></span>
                    <button type="button" @click="lastSyncCheckMessage = ''" class="opacity-75 hover:opacity-100 text-xs leading-none">&times;</button>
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
                        <template x-if="activeSchool.contact_person || activeSchool.contact_number">
                            <div>
                                <div class="text-xs font-bold truncate" x-text="activeSchool.contact_person || 'School Contact'"></div>
                                <div class="text-[10px] font-mono opacity-75" x-text="activeSchool.contact_number || 'No mobile number saved'"></div>
                            </div>
                        </template>
                        <template x-if="!activeSchool.contact_person && !activeSchool.contact_number">
                            <div class="text-xs font-semibold italic opacity-70">No school contact saved yet</div>
                        </template>
                    </div>
                    <div class="flex items-center gap-1.5 flex-shrink-0">
                        <template x-if="cleanPhone(activeSchool.contact_number)">
                            <div class="flex items-center gap-1.5">
                                <a :href="'tel:' + cleanPhone(activeSchool.contact_number)" class="px-2.5 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg text-[10px] font-bold flex items-center gap-1">
                                    <i data-lucide="phone" class="w-3 h-3"></i><span>Call</span>
                                </a>
                                <a :href="'sms:' + cleanPhone(activeSchool.contact_number) + '?body=' + encodeURIComponent('Good day! GKE Trucking delivery for ' + activeSchool.name + ' (DepEd ID: ' + activeSchool.school_id + ') is arriving.')"
                                   class="px-2.5 py-1.5 bg-blue-600 hover:bg-blue-700 text-white rounded-lg text-[10px] font-bold flex items-center gap-1">
                                    <i data-lucide="message-square" class="w-3 h-3"></i><span>SMS</span>
                                </a>
                            </div>
                        </template>
                        <template x-if="!cleanPhone(activeSchool.contact_number)">
                            <div class="flex items-center gap-1.5">
                                <button type="button" disabled class="px-2.5 py-1.5 bg-slate-200 dark:bg-slate-800 text-slate-400 rounded-lg text-[10px] font-bold flex items-center gap-1 cursor-not-allowed opacity-60">
                                    <i data-lucide="phone" class="w-3 h-3"></i><span>Call</span>
                                </button>
                                <button type="button" disabled class="px-2.5 py-1.5 bg-slate-200 dark:bg-slate-800 text-slate-400 rounded-lg text-[10px] font-bold flex items-center gap-1 cursor-not-allowed opacity-60">
                                    <i data-lucide="message-square" class="w-3 h-3"></i><span>SMS</span>
                                </button>
                            </div>
                        </template>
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
                                <template x-if="getStopWeather(stop.school_id)">
                                    <div class="mt-0.5 flex items-center gap-1 text-[9px] font-bold leading-none">
                                        <span x-text="getStopWeather(stop.school_id).current?.icon || '🌤️'"></span>
                                        <span x-text="(getStopWeather(stop.school_id).current?.temperature_c ?? '--') + '°C'"></span>
                                        <span class="opacity-75" x-text="'• ' + (getStopWeather(stop.school_id).current?.rain_probability ?? 0) + '%'"></span>
                                        <span x-show="getStopWeather(stop.school_id).advisory?.active"
                                              class="px-1 py-0.2 rounded bg-rose-600 text-white text-[8px] font-black uppercase">⚠</span>
                                    </div>
                                </template>
                            </div>
                        </button>
                    </template>
                </div>
            </div>

            <!-- ALL ASSIGNED STOPS COMPLETED SUMMARY CARD (prevents empty/hanging screen after final stop syncs) -->
            <div x-show="stops.length > 0 && remainingStopsCount === 0 && !viewingCompletedStop" x-cloak
                 class="rounded-2xl p-5 border shadow-sm text-center space-y-3"
                 :class="isDark ? 'bg-emerald-950/40 border-emerald-800 text-emerald-100' : 'bg-emerald-50 border-emerald-200 text-emerald-950'">
                <div class="w-12 h-12 rounded-full bg-emerald-600 text-white mx-auto flex items-center justify-center text-xl font-black shadow-sm">
                    ✓
                </div>
                <div>
                    <h2 class="text-sm font-black tracking-tight">All Assigned Stops Completed &amp; Synced</h2>
                    <p class="text-xs opacity-85 mt-1"
                       x-text="completedStopsCount + ' of ' + stops.length + ' school stops delivered (' + cartonsDeliveredCount + ' cartons).'"></p>
                    <p x-show="totalPendingSyncCount > 0" x-cloak
                       class="text-[11px] font-bold text-amber-700 dark:text-amber-300 mt-1"
                       x-text="totalPendingSyncCount + ' item(s) still queued offline on device — tap Check Sync when online.'"></p>
                </div>
                <div class="flex items-center justify-center gap-2 pt-1">
                    <button type="button" @click="checkSyncStatus()" :disabled="checkingSync"
                            class="px-3.5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-black shadow-xs transition flex items-center gap-1.5">
                        <span x-text="checkingSync ? 'Checking...' : '↻ Verify Sync with HQ'"></span>
                    </button>
                    <button type="button" @click="viewingCompletedStop = true"
                            class="px-3.5 py-2 rounded-xl border text-xs font-bold transition"
                            :class="isDark ? 'bg-slate-900 border-slate-700 text-slate-200 hover:bg-slate-800' : 'bg-white border-emerald-300 text-emerald-800 hover:bg-emerald-100'">
                        Review / Edit Stop POD
                    </button>
                </div>
            </div>

            <!-- EMPTY ROUTE FALLBACK (never leaves a broken/hanging card) -->
            <div x-show="stops.length === 0" x-cloak
                 class="rounded-2xl p-5 border shadow-sm text-center space-y-2.5"
                 :class="isDark ? 'bg-slate-950 border-slate-800 text-slate-200' : 'bg-white border-slate-200 text-slate-700'">
                <div class="text-sm font-black">No Active Stops Assigned Yet</div>
                <p class="text-xs opacity-75">Tap Check Sync to refresh your assigned route manifest from GKE Dispatch HQ.</p>
                <button type="button" @click="checkSyncStatus()" :disabled="checkingSync"
                        class="px-4 py-2 rounded-xl bg-royal-600 hover:bg-royal-700 text-white text-xs font-black transition">
                    <span x-text="checkingSync ? 'Checking...' : '↻ Check Sync & Refresh Route'"></span>
                </button>
            </div>

            <!-- 4. ACTIVE DESTINATION SCHOOL DETAILS & NAVIGATION -->
            <div x-show="stops.length > 0 && (remainingStopsCount > 0 || viewingCompletedStop)"
                 class="rounded-xl p-4 border shadow-sm transition-colors space-y-3"
                 :class="isDark ? 'bg-slate-950 border-slate-800' : 'bg-white border-slate-200'">
                <div x-show="remainingStopsCount === 0 && viewingCompletedStop" x-cloak
                     class="flex items-center justify-between pb-2 border-b text-[11px]"
                     :class="isDark ? 'border-slate-800 text-emerald-300' : 'border-slate-200 text-emerald-800'">
                    <span class="font-bold">Viewing Completed Stop</span>
                    <button type="button" @click="viewingCompletedStop = false" class="font-black underline">
                        ← Back to All Completed Summary
                    </button>
                </div>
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
                        <span class="opacity-70 flex-shrink-0">School Pin:</span>
                        <span class="font-mono text-royal-700 font-bold" x-text="Number(activeSchool.lat || 0).toFixed(5) + ', ' + Number(activeSchool.lng || 0).toFixed(5)"></span>
                    </div>
                    <div class="flex items-center justify-between gap-2 pt-0.5">
                        <span class="opacity-70 flex-shrink-0">Device GPS:</span>
                        <div class="flex items-center gap-1.5 min-w-0">
                            <button type="button" @click="handleGpsPillClick()"
                                    class="px-1.5 py-0.5 rounded text-[9px] font-black uppercase truncate text-left"
                                    :class="gpsStatusBadgeClass"
                                    x-text="gpsStatusLabel"></button>
                            <button type="button"
                                    @click="gpsQualityTier === 'blocked' ? openGpsHelpSheet() : refreshDeviceGps()"
                                    :disabled="gpsRefreshing"
                                    class="px-1.5 py-0.5 rounded text-[9px] font-bold flex-shrink-0 transition disabled:opacity-60"
                                    :class="gpsQualityTier === 'blocked'
                                        ? 'bg-rose-600 hover:bg-rose-500 text-white'
                                        : 'bg-slate-200 hover:bg-slate-300 dark:bg-slate-800 dark:hover:bg-slate-700'">
                                <span x-text="gpsRefreshing ? '...' : (gpsQualityTier === 'blocked' ? 'Enable' : 'Refresh GPS')"></span>
                            </button>
                        </div>
                    </div>
                </div>

                <!-- School Destination Weather Forecast (Open-Meteo + Offline IndexedDB/localStorage Fallback) -->
                <div class="rounded-lg border p-2.5 text-xs space-y-1.5 transition-colors"
                     :class="activeSchoolWeather?.advisory?.active
                        ? (isDark ? 'bg-rose-950/60 border-rose-700 text-rose-100' : 'bg-rose-50 border-rose-300 text-rose-950')
                        : (activeSchoolWeather?.advisory?.level === 'caution'
                            ? (isDark ? 'bg-amber-950/40 border-amber-700 text-amber-100' : 'bg-amber-50/80 border-amber-300 text-amber-950')
                            : (isDark ? 'bg-slate-900 border-slate-800 text-slate-200' : 'bg-sky-50/70 border-sky-200 text-slate-800'))">
                    <div class="flex items-center justify-between gap-2">
                        <div class="flex items-center gap-1.5 min-w-0">
                            <span class="text-base leading-none" x-text="activeSchoolWeather?.current?.icon || '🌤️'"></span>
                            <div class="min-w-0">
                                <div class="font-black text-[11px] truncate flex items-center gap-1.5">
                                    <span x-text="activeSchoolWeather ? ((activeSchoolWeather.current?.temperature_c ?? '--') + '°C • ' + (activeSchoolWeather.current?.label || 'Weather')) : (weatherLoading ? 'Checking school weather...' : 'Weather unavailable offline')"></span>
                                </div>
                                <div x-show="activeSchoolWeather" class="text-[10px] opacity-80 flex flex-wrap items-center gap-x-2 gap-y-0.5">
                                    <span x-text="'Rain: ' + (activeSchoolWeather?.current?.rain_probability ?? 0) + '% (24h max ' + (activeSchoolWeather?.forecast_24h?.max_rain_probability ?? 0) + '%)'"></span>
                                    <span x-text="'Wind: ' + (activeSchoolWeather?.current?.wind_speed_kmh ?? 0) + ' km/h'"></span>
                                    <span x-show="(activeSchoolWeather?.current?.precipitation_mm || 0) > 0"
                                          x-text="activeSchoolWeather?.current?.precipitation_mm + ' mm'"></span>
                                </div>
                            </div>
                        </div>
                        <div class="flex items-center gap-1 flex-shrink-0">
                            <template x-if="activeSchoolWeather && (!isOnline || activeSchoolWeather._offlineFallback)">
                                <span class="px-1.5 py-0.5 rounded bg-amber-200/90 text-amber-950 text-[9px] font-black whitespace-nowrap"
                                      x-text="'Offline cached (updated ' + formatWeatherAge(activeSchoolWeather.fetchedAt) + ')'"></span>
                            </template>
                            <template x-if="activeSchoolWeather && isOnline && !activeSchoolWeather._offlineFallback">
                                <button type="button" @click="fetchWeatherForStop(stops[activeStopIndex], true)"
                                        class="px-1.5 py-0.5 rounded bg-white/80 hover:bg-white dark:bg-slate-800 dark:hover:bg-slate-700 border border-slate-300/60 dark:border-slate-700 text-[9px] font-bold">
                                    ↻ Live
                                </button>
                            </template>
                            <button type="button" @click="openDelaySheet()"
                                    class="px-2 py-1 rounded-md bg-gradient-to-r from-amber-500 to-rose-600 hover:from-amber-400 hover:to-rose-500 text-white text-[9px] font-black whitespace-nowrap shadow-xs flex items-center gap-1">
                                <span>⚠</span>
                                <span>Report Delay</span>
                            </button>
                        </div>
                    </div>

                    <div x-show="activeSchoolWeather?.advisory?.active || activeSchoolWeather?.advisory?.level === 'caution'" x-cloak
                         class="px-2 py-1 rounded-md text-[10px] font-black flex items-center gap-1.5"
                         :class="activeSchoolWeather?.advisory?.active
                            ? 'bg-rose-600 text-white'
                            : 'bg-amber-200/80 text-amber-950'">
                        <span x-text="activeSchoolWeather?.advisory?.active ? '⚠️' : '🌧️'"></span>
                        <span x-text="activeSchoolWeather?.advisory?.title + (activeSchoolWeather?.advisory?.reasons?.length ? ' — ' + activeSchoolWeather.advisory.reasons.join(', ') : '')"></span>
                    </div>

                    <!-- Show latest reported delay on this stop if any -->
                    <div x-show="stops[activeStopIndex]?.latest_delay" x-cloak
                         class="px-2 py-1 rounded-md bg-amber-100 dark:bg-amber-950/70 border border-amber-300 dark:border-amber-700 text-amber-950 dark:text-amber-100 text-[10px] font-bold flex items-center justify-between gap-2">
                        <span class="truncate"
                              x-text="'🚧 Active Delay: ' + (stops[activeStopIndex]?.latest_delay?.category || '') + (stops[activeStopIndex]?.latest_delay?.notes ? ' — ' + stops[activeStopIndex].latest_delay.notes : '')"></span>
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
            <div x-show="stops.length > 0 && (remainingStopsCount > 0 || viewingCompletedStop)"
                 class="rounded-xl p-4 border shadow-sm transition-colors space-y-4"
                 :class="isDark ? 'bg-slate-950 border-slate-800' : 'bg-white border-slate-200'">
                <!-- Live IndexedDB Draft Persistence Indicator -->
                <div x-show="activeDraftPhotoCount > 0 || Boolean(signatureData)" x-cloak
                     class="px-2.5 py-1.5 rounded-lg border text-[11px] font-bold flex items-center justify-between gap-2"
                     :class="isDark ? 'bg-blue-950/50 border-blue-800 text-blue-200' : 'bg-blue-50 border-blue-200 text-blue-900'">
                    <span x-text="'💾 Draft protected in offline storage: ' + activeDraftPhotoCount + '/7 photos' + (signatureData ? ' + signature' : '')"></span>
                    <span class="text-[9px] uppercase font-black px-1.5 py-0.5 rounded bg-blue-600 text-white">Auto-Saved</span>
                </div>
                <div class="flex border-b text-xs font-bold" :class="isDark ? 'border-slate-800' : 'border-slate-200'">
                    <button @click="currentSection = 'A'; if (!selectedSlot || !selectedSlot.code.startsWith('DEL-')) selectedSlot = deliverySlots[0]"
                            class="flex-1 py-2 text-center border-b-2 transition"
                            :class="currentSection === 'A' ? 'border-royal-600 text-royal-600' : (isDark ? 'text-slate-400 border-transparent' : 'text-slate-500 border-transparent')">
                        Section A: Delivery (<span x-text="deliverySlots.filter(s => s.photoData).length"></span>/4)
                    </button>
                    <button @click="currentSection = 'B'; if (!selectedSlot || !selectedSlot.code.startsWith('ID-')) selectedSlot = idSlots[0]; $nextTick(() => renderSignatureToCanvas())"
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
                    <div class="p-2.5 rounded-lg border text-[11px] leading-snug"
                         :class="isDark ? 'bg-blue-950/60 border-blue-800 text-blue-200' : 'bg-blue-50 border-blue-200 text-blue-900'">
                        <span class="font-black">RA 10173 Data Privacy Notice:</span> Inform the school signatory that their official ID photo is captured solely for DepEd Order No. 41, s. 2021 delivery verification and billing audit.
                    </div>
                    <p class="text-[11px]" :class="isDark ? 'text-slate-400' : 'text-slate-600'">
                        Capture actual physical Signatory/Inspector Valid IDs (e.g., PRC Teacher ID, DepEd ID, UMID, PhilSys, or Driver's License) for Page 2 of the DepEd Collage.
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
                    <div class="p-2 bg-slate-900/90 text-white text-xs border-b border-slate-800 flex items-center justify-between gap-2">
                        <span class="font-bold text-blue-200 truncate" x-text="selectedSlot.code + ': ' + selectedSlot.label"></span>
                        <div class="flex items-center gap-1.5 flex-shrink-0">
                            <button type="button" @click="handleGpsPillClick()"
                                    class="px-1.5 py-0.5 rounded text-[9px] font-mono font-black flex-shrink-0"
                                    :class="gpsStatusBadgeClass"
                                    x-text="gpsShortLabel"></button>
                            <button type="button"
                                    @click="gpsQualityTier === 'blocked' ? openGpsHelpSheet() : refreshDeviceGps()"
                                    :disabled="gpsRefreshing"
                                    class="px-1.5 py-0.5 rounded text-[9px] font-black bg-white/15 hover:bg-white/25 text-white border border-white/20 disabled:opacity-50"
                                    x-text="gpsRefreshing ? '...' : (gpsQualityTier === 'blocked' ? 'Enable' : '↻ Refresh GPS')"></button>
                        </div>
                    </div>
                    <canvas id="watermarkCanvas" class="hidden"></canvas>
                    <div class="aspect-[4/3] relative flex items-center justify-center bg-black">
                        <template x-if="!selectedSlot.photoData">
                            <div class="text-center p-4 text-slate-400 space-y-1">
                                <i data-lucide="camera" class="w-8 h-8 mx-auto text-slate-500"></i>
                                <p class="text-xs font-semibold">Tap below to capture photo</p>
                                <p class="text-[10px] text-slate-500">Auto-resizes (max 1024px) &amp; burns GKE Emblem + GPS metadata</p>
                            </div>
                        </template>
                        <template x-if="selectedSlot.photoData">
                            <img :src="selectedSlot.photoData" class="w-full h-full object-contain bg-black" />
                        </template>
                    </div>
                    <div class="p-3 bg-slate-950">
                        <label class="w-full py-2.5 px-4 bg-royal-600 hover:bg-royal-500 text-white font-bold text-xs rounded-lg flex items-center justify-center gap-2 cursor-pointer shadow-md transition"
                               :class="processingPhoto ? 'opacity-60 pointer-events-none' : ''">
                            <i data-lucide="camera" class="w-4 h-4"></i>
                            <span x-text="processingPhoto ? 'Compressing & Watermarking...' : (selectedSlot.photoData ? 'Re-take Photo' : 'Capture & Burn Watermark')"></span>
                            <input type="file" accept="image/*" capture="environment" :disabled="processingPhoto" @change="processCapturedPhoto($event)" class="hidden" />
                        </label>
                    </div>
                </div>

                <!-- Receiver Sign-Off Details & Digital Signature (Section B only — auto-saved into IndexedDB draft_pods) -->
                <div x-show="currentSection === 'B'" x-cloak
                     class="rounded-xl p-3 border space-y-2.5"
                     :class="isDark ? 'bg-slate-900/70 border-slate-800' : 'bg-slate-50 border-slate-200'">
                    <div class="space-y-0.5">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-[11px] font-black uppercase tracking-wider text-royal-600 dark:text-blue-300">
                                Receiver Sign-Off &amp; Signature
                            </span>
                            <span class="text-[10px] font-bold px-2 py-0.5 rounded-full"
                                  :class="signatureData ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 dark:bg-slate-800 text-slate-600 dark:text-slate-400'"
                                  x-text="signatureData ? '✓ Signature Saved' : 'Optional / Tap to sign'"></span>
                        </div>
                        <p class="text-[11px] font-medium" :class="isDark ? 'text-slate-400' : 'text-slate-500'">
                            Digital handover receipt for HQ audit &amp; billing verification
                        </p>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 text-xs">
                        <div>
                            <label class="block text-[10px] font-bold uppercase opacity-70 mb-0.5">Received By (Name)</label>
                            <input type="text" x-model="receiverDraft.name" @input="persistActiveStopDraft()"
                                   placeholder="School Custodian / Principal"
                                   class="w-full px-2.5 py-1.5 rounded-lg border text-xs font-semibold outline-none focus:border-royal-500"
                                   :class="isDark ? 'bg-slate-950 border-slate-700 text-white' : 'bg-white border-slate-300 text-slate-900'" />
                        </div>
                        <div>
                            <label class="block text-[10px] font-bold uppercase opacity-70 mb-0.5">Position / Designation</label>
                            <input type="text" x-model="receiverDraft.position" @input="persistActiveStopDraft()"
                                   placeholder="Property Custodian / School Head"
                                   class="w-full px-2.5 py-1.5 rounded-lg border text-xs font-semibold outline-none focus:border-royal-500"
                                   :class="isDark ? 'bg-slate-950 border-slate-700 text-white' : 'bg-white border-slate-300 text-slate-900'" />
                        </div>
                        <div class="sm:col-span-2">
                            <label class="block text-[10px] font-bold uppercase opacity-70 mb-0.5">Receiver Mobile Number</label>
                            <input type="tel" x-model="receiverDraft.contact" @input="persistActiveStopDraft()"
                                   placeholder="e.g. 0917-xxx-xxxx"
                                   class="w-full px-2.5 py-1.5 rounded-lg border text-xs font-semibold outline-none focus:border-royal-500"
                                   :class="isDark ? 'bg-slate-950 border-slate-700 text-white' : 'bg-white border-slate-300 text-slate-900'" />
                        </div>
                    </div>

                    <div class="space-y-1">
                        <div class="flex items-center justify-between text-[10px]">
                            <span class="font-bold uppercase opacity-70">Receiver Digital Signature</span>
                            <button type="button" @click="clearSignature()" x-show="signatureData" x-cloak
                                    class="text-rose-600 hover:underline font-bold">
                                Clear Signature
                            </button>
                        </div>
                        <div class="rounded-lg border overflow-hidden bg-white relative"
                             :class="isDark ? 'border-slate-700' : 'border-slate-300'">
                            <canvas id="signatureCanvas" width="380" height="110"
                                    @pointerdown="startSignature($event)"
                                    @pointermove="moveSignature($event)"
                                    @pointerup="endSignature()"
                                    @pointerleave="endSignature()"
                                    class="w-full h-24 touch-none cursor-crosshair block bg-white"></canvas>
                            <div x-show="!signatureData"
                                 class="pointer-events-none absolute inset-0 flex items-center justify-center text-[11px] font-semibold text-slate-400">
                                Sign here with finger or stylus (auto-saved offline)
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 6. COMPLETE STOP & SYNC PHOTOS -->
            <button x-show="stops.length > 0 && (remainingStopsCount > 0 || viewingCompletedStop)"
                    @click="completeDelivery()" :disabled="syncing"
                    class="w-full py-3.5 text-white font-black text-sm rounded-xl shadow-lg flex items-center justify-center gap-2 transition"
                    :class="activeDraftPhotoCount >= 7
                        ? 'bg-gradient-to-r from-emerald-600 to-royal-700 hover:from-emerald-500 hover:to-royal-600'
                        : 'bg-gradient-to-r from-royal-700 to-indigo-600 hover:from-royal-600 hover:to-indigo-500'">
                <i data-lucide="check-circle" class="w-5 h-5"></i>
                <span x-text="syncing ? 'Syncing POD Photos to GKE Server...' : ('Complete Stop ' + (activeStopIndex + 1) + ' & Sync (' + activeDraftPhotoCount + '/7 Photos)')"></span>
            </button>

            <!-- 7. COMPLETED TODAY / DELIVERED STOPS (✓) LIST -->
            <div x-show="completedStops.length > 0" x-cloak
                 class="rounded-xl p-3.5 border shadow-sm space-y-2.5"
                 :class="isDark ? 'bg-slate-950 border-slate-800' : 'bg-white border-slate-200'">
                <div class="flex items-center justify-between gap-2">
                    <div class="flex items-center gap-1.5">
                        <span class="w-5 h-5 rounded-full bg-emerald-600 text-white text-[10px] font-black flex items-center justify-center">✓</span>
                        <h3 class="text-xs font-black uppercase tracking-wider" :class="isDark ? 'text-emerald-300' : 'text-emerald-800'">
                            Completed Today / Delivered Stops (✓)
                        </h3>
                    </div>
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-black bg-emerald-100 text-emerald-800"
                          x-text="completedStops.length + ' Done'"></span>
                </div>

                <div class="space-y-2">
                    <template x-for="cStop in completedStops" :key="'done-' + (cStop.project_id || 1) + '-' + (cStop.school_db_id || cStop.school_id)">
                        <button type="button" @click="openCompletedStop(cStop)"
                                class="w-full text-left p-2.5 rounded-xl border transition flex items-start justify-between gap-2"
                                :class="isDark ? 'bg-slate-900/90 border-slate-800 hover:border-emerald-700' : 'bg-emerald-50/50 border-emerald-200 hover:bg-emerald-50'">
                            <div class="min-w-0 space-y-0.5">
                                <div class="flex flex-wrap items-center gap-1">
                                    <span class="px-1.5 py-0.2 rounded text-[9px] font-black uppercase"
                                          :class="projectBadgeClass(cStop.project_code)"
                                          x-text="cStop.project_code || 'SME2'"></span>
                                    <span class="font-mono text-[9px] opacity-70" x-text="'ID: ' + cStop.school_id"></span>
                                    <span x-show="cStop.photos_count > 0"
                                          class="text-[9px] font-bold px-1.5 py-0.2 rounded bg-blue-100 text-blue-800"
                                          x-text="cStop.photos_count + '/7 photos'"></span>
                                </div>
                                <div class="text-xs font-bold leading-snug truncate" :class="isDark ? 'text-white' : 'text-slate-900'" x-text="cStop.school_name"></div>
                                <div class="text-[10px] opacity-80 flex flex-wrap items-center gap-x-2 gap-y-0.5">
                                    <span x-text="'Receiver: ' + (cStop.delivery_recipient_name || cStop.received_by || cStop.contact_person || 'School Signatory')"></span>
                                    <span x-show="cStop.delivered_at || cStop.date_received"
                                          x-text="'• ' + formatDeliveredAt(cStop.delivered_at || cStop.date_received)"></span>
                                </div>
                            </div>
                            <span class="px-2 py-0.5 rounded-full text-[9px] font-black whitespace-nowrap flex-shrink-0"
                                  :class="isStopQueuedOffline(cStop)
                                      ? 'bg-amber-200 text-amber-950'
                                      : 'bg-emerald-600 text-white'"
                                  x-text="isStopQueuedOffline(cStop) ? '⏳ Queued Offline' : '✓ Delivered & Synced'"></span>
                        </button>
                    </template>
                </div>
            </div>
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
                                   : (driverIsAllRegions
                                       ? ('All Regions • ' + (activeRegionGc?.region || 'Team') + ' Group Chat')
                                       : ((activeRegionGc?.region || authUser?.assigned_region || 'Region') + ' Team Group Chat'))"></p>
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
                        <span class="truncate" x-text="driverIsAllRegions ? 'All Regions GC' : ((activeRegionGc?.region || authUser?.assigned_region || 'Regional') + ' Team GC')"></span>
                        <span x-show="totalGroupUnread > 0"
                              class="px-1.5 rounded-full text-[9px] font-black bg-rose-500 text-white"
                              x-text="totalGroupUnread"></span>
                    </button>
                </div>

                <!-- Region Switcher Strip for All-Regions Drivers -->
                <div x-show="driverChatTab === 'region_gc' && driverGroupChannels.length > 1" x-cloak
                     class="px-2.5 py-2 bg-white dark:bg-slate-900 border-b border-slate-200 dark:border-slate-800 flex items-center gap-1.5 overflow-x-auto text-[10px]">
                    <span class="text-[9px] font-black uppercase tracking-wider text-slate-400 flex-shrink-0">Region:</span>
                    <template x-for="ch in driverGroupChannels" :key="ch.id">
                        <button type="button" @click="selectDriverRegionGc(ch.id)"
                                class="px-2.5 py-1 rounded-full font-bold whitespace-nowrap inline-flex items-center gap-1 border transition flex-shrink-0"
                                :class="Number(activeRegionGc?.id) === Number(ch.id)
                                    ? 'bg-royal-700 text-white border-royal-700 shadow-xs'
                                    : 'bg-slate-50 dark:bg-slate-800 text-slate-700 dark:text-slate-200 border-slate-200 dark:border-slate-700 hover:border-royal-400'">
                            <span x-text="ch.region || ch.name"></span>
                            <span x-show="(ch.unread_count || 0) > 0"
                                  class="px-1.5 rounded-full text-[9px] font-black bg-rose-500 text-white"
                                  x-text="ch.unread_count"></span>
                        </button>
                    </template>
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
                           :placeholder="driverChatTab === 'direct' ? ('Message ' + (driverCoordChannel?.name || coordinator.name) + '...') : ('Message ' + (activeRegionGc?.region || 'Regional') + ' Team GC...')"
                           class="flex-1 px-3 py-2 text-xs bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl focus:outline-none focus:ring-2 focus:ring-royal-500">
                    <button type="submit" :disabled="!newChatText.trim() || !activeDriverChannelId" class="px-3.5 py-2 bg-royal-600 hover:bg-royal-700 text-white rounded-xl text-xs font-bold disabled:opacity-40">Send</button>
                </form>
            </div>
        </div>

        <!-- FAST MOBILE SHEET: REPORT WEATHER / FIELD DELAY (Offline-First IndexedDB Queue) -->
        <div x-show="delaySheetOpen" x-cloak @keydown.escape.window="if (delaySheetOpen) delaySheetOpen = false"
             class="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-slate-950/65 backdrop-blur-xs">
            <div @click.away="delaySheetOpen = false"
                 class="w-full max-w-md rounded-t-2xl sm:rounded-2xl shadow-2xl border overflow-hidden flex flex-col max-h-[88vh]"
                 :class="isDark ? 'bg-slate-950 border-slate-800 text-slate-100' : 'bg-white border-slate-200 text-slate-900'">
                <!-- Sheet Header -->
                <div class="px-4 py-3.5 bg-gradient-to-r from-amber-600 to-rose-600 text-white flex items-center justify-between">
                    <div class="min-w-0">
                        <div class="text-xs font-black uppercase tracking-wider flex items-center gap-1.5">
                            <span>⚠️</span>
                            <span>Report Weather / Field Delay</span>
                        </div>
                        <div class="text-[11px] text-amber-100 truncate mt-0.5"
                             x-text="activeSchool.name + (activeSchool.school_id ? ' (ID: ' + activeSchool.school_id + ')' : '')"></div>
                    </div>
                    <button type="button" @click="delaySheetOpen = false" class="text-white/80 hover:text-white text-xl leading-none px-1">&times;</button>
                </div>

                <!-- Sheet Body -->
                <form @submit.prevent="submitDelayReport()" class="p-4 space-y-3.5 overflow-y-auto text-xs">
                    <!-- 1-Tap Category Pills -->
                    <div class="space-y-2">
                        <label class="block text-[10px] font-black uppercase tracking-wider opacity-75">
                            1. Tap Delay Reason *
                        </label>
                        <div class="grid grid-cols-1 gap-2">
                            <template x-for="cat in delayCategoryOptions" :key="cat.value">
                                <button type="button" @click="delayForm.category = cat.value"
                                        class="w-full px-3.5 py-2.5 rounded-xl border-2 text-left flex items-center justify-between gap-2 transition font-bold"
                                        :class="delayForm.category === cat.value
                                            ? 'bg-rose-50 dark:bg-rose-950/60 border-rose-500 text-rose-900 dark:text-rose-100 shadow-xs'
                                            : (isDark ? 'bg-slate-900 border-slate-800 text-slate-200 hover:border-slate-700' : 'bg-slate-50 border-slate-200 text-slate-800 hover:border-amber-300')">
                                    <div class="flex items-center gap-2.5">
                                        <span class="text-lg leading-none" x-text="cat.icon"></span>
                                        <div>
                                            <div class="text-xs font-black leading-tight" x-text="cat.shortLabel"></div>
                                            <div class="text-[10px] opacity-70 font-medium" x-text="cat.hint"></div>
                                        </div>
                                    </div>
                                    <span x-show="delayForm.category === cat.value" class="text-rose-600 dark:text-rose-400 font-black">✓</span>
                                </button>
                            </template>
                        </div>
                    </div>

                    <!-- Optional Short Note -->
                    <div>
                        <label class="block text-[10px] font-black uppercase tracking-wider opacity-75 mb-1">
                            2. Short Field Note (Optional)
                        </label>
                        <textarea x-model="delayForm.notes" rows="2" maxlength="400"
                                  placeholder="e.g. Barangay bridge knee-deep flood, rerouting via highway (+45 mins)..."
                                  class="w-full px-3 py-2 rounded-xl border text-xs focus:outline-none focus:ring-2 focus:ring-amber-500"
                                  :class="isDark ? 'bg-slate-900 border-slate-700 text-white' : 'bg-slate-50 border-slate-300 text-slate-900'"></textarea>
                    </div>

                    <!-- Auto-Captured GPS Strip -->
                    <div class="px-3 py-2 rounded-xl border text-[11px] flex items-center justify-between gap-2"
                         :class="isDark ? 'bg-slate-900 border-slate-800 text-slate-300' : 'bg-slate-50 border-slate-200 text-slate-700'">
                        <div>
                            <div class="text-[9px] font-black uppercase opacity-70">Auto-Captured GPS Coordinates</div>
                            <div class="font-mono font-bold"
                                 x-text="(delayForm.latitude !== null && delayForm.longitude !== null) ? (Number(delayForm.latitude).toFixed(5) + ', ' + Number(delayForm.longitude).toFixed(5) + ' (' + delayForm.gpsTag + ')') : 'Acquiring GPS...'"></div>
                        </div>
                        <span class="px-2 py-0.5 rounded-full text-[9px] font-black uppercase"
                              :class="isOnline ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-900'"
                              x-text="isOnline ? 'Live Alert' : 'Offline Queue'"></span>
                    </div>

                    <!-- Offline Info Note -->
                    <div x-show="!isOnline" x-cloak
                         class="p-2.5 rounded-xl bg-amber-50 dark:bg-amber-950/60 border border-amber-300 dark:border-amber-700 text-amber-900 dark:text-amber-100 text-[11px] font-semibold">
                        Zero signal detected &mdash; this delay report will be saved in IndexedDB (<code class="font-mono">pendingDelays</code>) and sent automatically to Dispatch &amp; Regional Chat as soon as signal returns.
                    </div>

                    <div class="flex items-center gap-2 pt-1">
                        <button type="button" @click="delaySheetOpen = false"
                                class="px-4 py-2.5 rounded-xl border font-bold text-xs"
                                :class="isDark ? 'bg-slate-900 border-slate-700 text-slate-300' : 'bg-slate-100 border-slate-200 text-slate-700'">
                            Cancel
                        </button>
                        <button type="submit" :disabled="!delayForm.category || submittingDelay"
                                class="flex-1 py-2.5 px-4 rounded-xl bg-gradient-to-r from-amber-600 to-rose-600 hover:from-amber-500 hover:to-rose-500 disabled:opacity-40 text-white font-black text-xs shadow-sm transition">
                            <span x-text="submittingDelay ? 'Reporting...' : (isOnline ? '⚠️ Send Delay Advisory Now' : '📥 Queue Delay Offline')"></span>
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- GPS PERMISSION & LOCATION HELP MOBILE SHEET -->
        <div x-show="gpsHelpSheetOpen" x-cloak class="absolute inset-0 z-50 flex flex-col justify-end bg-slate-950/65 backdrop-blur-xs">
            <div class="rounded-t-2xl shadow-2xl border-t max-h-[88%] flex flex-col overflow-hidden"
                 :class="isDark ? 'bg-slate-950 border-slate-700 text-white' : 'bg-white border-slate-200 text-slate-900'">
                <div class="px-4 py-3 bg-gradient-to-r from-rose-600 to-amber-600 text-white flex items-center justify-between">
                    <div class="flex items-center gap-2 min-w-0">
                        <span class="text-base leading-none">📍</span>
                        <div class="min-w-0">
                            <div class="text-xs font-black uppercase tracking-wider">Enable High-Accuracy GPS</div>
                            <div class="text-[10px] text-rose-100 truncate">Required for live DepEd POD photo watermarks</div>
                        </div>
                    </div>
                    <button type="button" @click="gpsHelpSheetOpen = false" class="p-1.5 rounded-lg hover:bg-white/15">
                        <i data-lucide="x" class="w-4 h-4"></i>
                    </button>
                </div>

                <div class="p-4 space-y-3 overflow-y-auto text-xs">
                    <div class="p-2.5 rounded-xl border text-[11px] font-semibold"
                         :class="gpsQualityTier === 'blocked'
                            ? 'bg-rose-50 dark:bg-rose-950/50 border-rose-300 dark:border-rose-700 text-rose-900 dark:text-rose-100'
                            : 'bg-amber-50 dark:bg-amber-950/50 border-amber-300 dark:border-amber-700 text-amber-900 dark:text-amber-100'">
                        <div class="font-black" x-text="'Current GPS Status: ' + gpsPillText"></div>
                        <div x-show="gpsErrorMessage" class="mt-0.5 opacity-90" x-text="gpsErrorMessage"></div>
                        <div class="mt-1 opacity-85">
                            Without live GPS, photo watermarks will stamp <span class="font-black">School Pin Fallback</span> coordinates instead of <span class="font-black">Device GPS (±Xm)</span>.
                        </div>
                    </div>

                    <div class="space-y-2">
                        <div class="text-[11px] font-black uppercase tracking-wider text-royal-600 dark:text-blue-300">
                            How to Allow Location in Chrome / Android
                        </div>
                        <ol class="space-y-1.5 text-[11px] list-decimal list-inside leading-relaxed"
                            :class="isDark ? 'text-slate-300' : 'text-slate-700'">
                            <li>Tap the <strong>Tune / Lock icon</strong> on the left side of Chrome&rsquo;s address bar.</li>
                            <li>Tap <strong>Permissions</strong> &rarr; <strong>Location</strong> and switch it to <strong>Allow</strong>.</li>
                            <li>Open Android <strong>Settings &rarr; Location</strong> and make sure <strong>Use Location</strong> &amp; <strong>Google Location Accuracy</strong> are turned ON.</li>
                            <li>Step near an open window or outdoors, then tap <strong>Retry / Enable GPS Now</strong> below.</li>
                        </ol>
                        <div class="text-[10px] opacity-75 pt-1">
                            <strong>iPhone / Safari:</strong> Settings &rarr; Privacy &amp; Security &rarr; Location Services &rarr; Safari Websites &rarr; <em>While Using the App</em> + <em>Precise Location</em>.
                        </div>
                    </div>

                    <div class="flex items-center gap-2 pt-2">
                        <button type="button" @click="gpsHelpSheetOpen = false"
                                class="px-4 py-2.5 rounded-xl border font-bold text-xs"
                                :class="isDark ? 'bg-slate-900 border-slate-700 text-slate-300' : 'bg-slate-100 border-slate-200 text-slate-700'">
                            Close
                        </button>
                        <button type="button" @click="requestGpsAccess()" :disabled="gpsRefreshing"
                                class="flex-1 py-2.5 px-4 rounded-xl bg-gradient-to-r from-emerald-600 to-royal-600 hover:from-emerald-500 hover:to-royal-500 disabled:opacity-50 text-white font-black text-xs shadow-sm transition">
                            <span x-text="gpsRefreshing ? 'Requesting High-Accuracy GPS...' : '📍 Retry / Enable GPS Now'"></span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        // =====================================================================
        // IndexedDB Persistent Offline Storage (replaces 5MB-capped localStorage)
        // Stores large multi-photo delivery payloads & offline assigned stops
        // =====================================================================
        const GkeDriverStore = (() => {
            const DB_NAME = 'gke_driver_pwa_db';
            const DB_VERSION = 3;
            const STORE_KEY_PATHS = {
                offline_queue: 'queueId',
                kv_cache: 'key',
                pendingDelays: 'delayQueueId',
                draft_pods: 'draftKey'
            };
            let dbPromise = null;

            function ensureObjectStores(idb) {
                for (const [storeName, keyPath] of Object.entries(STORE_KEY_PATHS)) {
                    if (!idb.objectStoreNames.contains(storeName)) {
                        idb.createObjectStore(storeName, { keyPath });
                    }
                }
            }

            function open(minVersion = DB_VERSION) {
                if (dbPromise && minVersion <= DB_VERSION) return dbPromise;
                const targetVersion = Math.max(DB_VERSION, Number(minVersion || DB_VERSION));
                const promise = new Promise((resolve, reject) => {
                    if (typeof indexedDB === 'undefined') {
                        return reject(new Error('IndexedDB unavailable'));
                    }
                    let req;
                    try {
                        req = indexedDB.open(DB_NAME, targetVersion);
                    } catch (err) {
                        dbPromise = null;
                        return reject(err);
                    }
                    req.onupgradeneeded = () => {
                        ensureObjectStores(req.result);
                    };
                    req.onsuccess = () => {
                        const idb = req.result;
                        idb.onversionchange = () => {
                            try { idb.close(); } catch (_) {}
                            dbPromise = null;
                        };
                        idb.onclose = () => {
                            dbPromise = null;
                        };
                        resolve(idb);
                    };
                    req.onerror = () => {
                        dbPromise = null;
                        reject(req.error || new Error('IndexedDB open failed'));
                    };
                    req.onblocked = () => {
                        dbPromise = null;
                        reject(new Error('IndexedDB upgrade blocked by another tab'));
                    };
                });
                dbPromise = promise;
                return promise;
            }

            async function ensureStoreReady(storeName) {
                let idb = await open();
                if (!idb.objectStoreNames.contains(storeName)) {
                    // Self-heal missing object store instead of throwing NotFoundError
                    const nextVer = Math.max(DB_VERSION, Number(idb.version || 1) + 1);
                    try { idb.close(); } catch (_) {}
                    dbPromise = null;
                    idb = await open(nextVer);
                }
                return idb;
            }

            async function withStore(storeName, mode, fn) {
                const idb = await ensureStoreReady(storeName);
                return new Promise((resolve, reject) => {
                    const tx = idb.transaction(storeName, mode);
                    const store = tx.objectStore(storeName);
                    const result = fn(store);
                    tx.oncomplete = () => resolve(result?._resolvedValue ?? result?.result);
                    tx.onerror = () => reject(tx.error || new Error('IndexedDB transaction failed'));
                    tx.onabort = () => reject(tx.error || new Error('IndexedDB transaction aborted'));
                });
            }

            return {
                DB_NAME,
                DB_VERSION,
                async getQueue() {
                    try {
                        const idb = await ensureStoreReady('offline_queue');
                        return await new Promise((resolve, reject) => {
                            const tx = idb.transaction('offline_queue', 'readonly');
                            const req = tx.objectStore('offline_queue').getAll();
                            req.onsuccess = () => {
                                const rows = req.result || [];
                                rows.sort((a, b) => Number(a.queuedAt || 0) - Number(b.queuedAt || 0));
                                resolve(rows);
                            };
                            req.onerror = () => reject(req.error);
                        });
                    } catch (_) {
                        return [];
                    }
                },
                async addQueueItem(payload) {
                    const item = {
                        ...payload,
                        queueId: payload.queueId || `q_${Date.now()}_${Math.random().toString(36).slice(2, 8)}`,
                        queuedAt: payload.queuedAt || Date.now()
                    };
                    await withStore('offline_queue', 'readwrite', store => store.put(item));
                    return item;
                },
                async deleteQueueItem(queueId) {
                    if (!queueId) return;
                    await withStore('offline_queue', 'readwrite', store => store.delete(queueId));
                },
                async getPendingDelays() {
                    try {
                        const idb = await ensureStoreReady('pendingDelays');
                        return await new Promise((resolve, reject) => {
                            const tx = idb.transaction('pendingDelays', 'readonly');
                            const req = tx.objectStore('pendingDelays').getAll();
                            req.onsuccess = () => {
                                const rows = req.result || [];
                                rows.sort((a, b) => Number(a.queuedAt || 0) - Number(b.queuedAt || 0));
                                resolve(rows);
                            };
                            req.onerror = () => reject(req.error);
                        });
                    } catch (_) {
                        return [];
                    }
                },
                async addPendingDelay(payload) {
                    const item = {
                        ...payload,
                        delayQueueId: payload.delayQueueId || `delay_${Date.now()}_${Math.random().toString(36).slice(2, 8)}`,
                        queuedAt: payload.queuedAt || Date.now()
                    };
                    await withStore('pendingDelays', 'readwrite', store => store.put(item));
                    return item;
                },
                async deletePendingDelay(delayQueueId) {
                    if (!delayQueueId) return;
                    await withStore('pendingDelays', 'readwrite', store => store.delete(delayQueueId));
                },
                async putCache(key, value) {
                    try {
                        await withStore('kv_cache', 'readwrite', store => store.put({ key, value, updatedAt: Date.now() }));
                    } catch (_) {}
                },
                async getCache(key) {
                    try {
                        const idb = await ensureStoreReady('kv_cache');
                        return await new Promise((resolve) => {
                            const tx = idb.transaction('kv_cache', 'readonly');
                            const req = tx.objectStore('kv_cache').get(key);
                            req.onsuccess = () => resolve(req.result?.value ?? null);
                            req.onerror = () => resolve(null);
                        });
                    } catch (_) {
                        return null;
                    }
                },
                async putDraftPod(draft) {
                    if (!draft || !draft.draftKey) return null;
                    const record = {
                        ...draft,
                        draftKey: String(draft.draftKey),
                        updatedAt: Date.now()
                    };
                    try {
                        await withStore('draft_pods', 'readwrite', store => store.put(record));
                    } catch (_) {}
                    return record;
                },
                async getDraftPod(draftKey) {
                    if (!draftKey) return null;
                    try {
                        const idb = await ensureStoreReady('draft_pods');
                        return await new Promise((resolve) => {
                            const tx = idb.transaction('draft_pods', 'readonly');
                            const req = tx.objectStore('draft_pods').get(String(draftKey));
                            req.onsuccess = () => resolve(req.result ?? null);
                            req.onerror = () => resolve(null);
                        });
                    } catch (_) {
                        return null;
                    }
                },
                async getAllDraftPods() {
                    try {
                        const idb = await ensureStoreReady('draft_pods');
                        return await new Promise((resolve) => {
                            const tx = idb.transaction('draft_pods', 'readonly');
                            const req = tx.objectStore('draft_pods').getAll();
                            req.onsuccess = () => resolve(req.result || []);
                            req.onerror = () => resolve([]);
                        });
                    } catch (_) {
                        return [];
                    }
                },
                async deleteDraftPod(draftKey) {
                    if (!draftKey) return;
                    try {
                        await withStore('draft_pods', 'readwrite', store => store.delete(String(draftKey)));
                    } catch (_) {}
                }
            };
        })();

        function safeCreateIcons() {
            try {
                if (typeof lucide !== 'undefined' && typeof lucide.createIcons === 'function') {
                    lucide.createIcons();
                }
            } catch (_) {}
        }

        function safeGetDarkPref() {
            try { return localStorage.getItem('gke_driver_theme') === 'dark'; } catch (_) { return false; }
        }

        const DELIVERY_SLOT_TEMPLATES = [
            { code: 'DEL-1', label: 'School Gate & Signage with Delivery Truck' },
            { code: 'DEL-2', label: 'Unloading & Cargo Boxes with School ID Whiteboard' },
            { code: 'DEL-3', label: 'Equipment Staging & Count Inside Room' },
            { code: 'DEL-4', label: 'School Head / Custodian Wet-Ink Signing of IAR' }
        ];
        const ID_SLOT_TEMPLATES = [
            { code: 'ID-1', label: "Inspector 1 Valid ID (e.g., PRC ID, DepEd ID, or Gov't ID)" },
            { code: 'ID-2', label: "Inspector 2 Valid ID (e.g., UMID, PRC ID, or Gov't ID)" },
            { code: 'ID-3', label: "Property Custodian Valid ID (e.g., DepEd ID, PRC ID, or Gov't ID)" }
        ];

        function buildSlotsFromSaved(templates, savedMap = {}) {
            return templates.map(t => {
                const prev = savedMap[t.code] || null;
                return {
                    code: t.code,
                    label: t.label,
                    photoData: prev?.photoData || null,
                    capture_lat: prev?.capture_lat ?? null,
                    capture_lng: prev?.capture_lng ?? null,
                    altitude_msnm: prev?.altitude_msnm ?? null,
                    gps_source: prev?.gps_source || null,
                    captured_at: prev?.captured_at || null,
                    original_sha256: prev?.original_sha256 || null,
                    watermarked_sha256: prev?.watermarked_sha256 || null
                };
            });
        }

        function driverApp() {
            return {
                authUser: window.__GKE_USER__ || null,
                isDark: safeGetDarkPref(),
                isOnline: navigator.onLine,
                sessionExpired: false,
                currentSection: 'A',
                offlineQueue: [],
                pendingDelays: [],
                delaySheetOpen: false,
                submittingDelay: false,
                delayCategoryOptions: [
                    { value: 'Typhoon / Heavy Rain', shortLabel: 'Typhoon / Heavy Rain', icon: '⛈️', hint: 'Severe storm, zero visibility, landslide risk' },
                    { value: 'Flooded / Impassable Road', shortLabel: 'Flood / Road Block', icon: '🌊', hint: 'Flooded highway, washed-out bridge, road closure' },
                    { value: 'Truck Mechanical Issue', shortLabel: 'Truck Breakdown', icon: '🔧', hint: 'Flat tire, engine trouble, hydraulic/brake fault' },
                    { value: 'School / Signatory Delay', shortLabel: 'School Signing Delay', icon: '🏫', hint: 'School closed, custodian/principal unavailable' },
                    { value: 'No Signal / Other', shortLabel: 'No Signal / Other', icon: '📡', hint: 'Other field hold or checkpoint delay' }
                ],
                delayForm: {
                    category: 'Typhoon / Heavy Rain',
                    notes: '',
                    latitude: null,
                    longitude: null,
                    gpsTag: 'SCHOOL PIN'
                },
                isSyncing: false,
                syncing: false,
                checkingSync: false,
                syncPendingFollowUp: false,
                onlineDebounceTimer: null,
                processingPhoto: false,
                statusBanner: '',
                statusBannerType: 'ok',
                statusTimer: null,
                syncConfirmationBanner: null,
                lastSyncCheckMessage: '',
                lastSyncCheckType: 'ok',
                viewingCompletedStop: false,
                routingMode: 'osrm',
                routeDistanceKm: '0.0',

                // Live Device GPS state with permission tracking & School Pin fallback
                gpsPermissionState: 'prompt', // 'granted' | 'prompt' | 'denied' | 'unavailable'
                gpsErrorMessage: '',
                gpsRefreshing: false,
                gpsHelpSheetOpen: false,
                gpsState: {
                    lat: null,
                    lng: null,
                    altitude: null,
                    accuracy: null,
                    source: 'school_pin', // 'device_gps' | 'cached_gps' | 'school_pin'
                    updatedAt: 0
                },
                gpsWatchId: null,

                coordinator: { name: 'GKE Dispatch HQ', phone: '' },
                chatOpen: false,
                driverChatTab: 'direct', // 'direct' | 'region_gc'
                driverCoordChannel: null,
                driverRegionGc: null,
                driverGroupChannels: [],
                driverIsAllRegions: false,
                selectedRegionGcId: null,
                chatTotalUnread: 0,
                chatMessages: [],
                newChatText: '',

                stops: [],
                activeStopIndex: 0,
                activeSchool: {
                    id: 1, school_id: '', name: 'Loading assigned stop...',
                    projectId: 1, projectCode: 'SME2', projectName: '',
                    cargoType: '',
                    address: '',
                    municipality: '', province: '', region: '',
                    altitude: '0.0msnm', contractNo: '',
                    lotNo: 'NO LOTS ASSIGNED', lotAllocations: {}, cartons: 0, consignor: '',
                    truckPlate: '', contact_person: '',
                    contact_position: '', contact_number: '',
                    lat: 10.3157, lng: 123.8854
                },

                // Per-stop draft POD storage (IndexedDB draft_pods keyed by `${projectId}_${schoolId}`)
                draftPodsByKey: {},
                stopPhotosMap: {},
                receiverDraft: { name: '', position: '', contact: '' },
                signatureData: null,
                isDrawingSignature: false,
                // Per-stop weather forecast keyed by school_id (cached in IndexedDB & localStorage with fetchedAt)
                weatherBySchoolId: {},
                weatherLoading: false,
                deliverySlots: buildSlotsFromSaved(DELIVERY_SLOT_TEMPLATES, {}),
                idSlots: buildSlotsFromSaved(ID_SLOT_TEMPLATES, {}),
                selectedSlot: null,
                map: null,
                routeLayer: null,
                watermarkLogoImg: null,

                showBanner(msg, type = 'ok', ms = 4500) {
                    this.statusBanner = msg;
                    this.statusBannerType = type;
                    if (this.statusTimer) clearTimeout(this.statusTimer);
                    if (ms > 0) this.statusTimer = setTimeout(() => { this.statusBanner = ''; }, ms);
                },

                get routeCacheKey() {
                    return `cached_route_${this.authUser?.id || 'default'}`;
                },
                get totalPendingSyncCount() {
                    return (this.offlineQueue?.length || 0) + (this.pendingDelays?.length || 0);
                },
                get draftPhotosCacheKey() {
                    return `draft_stop_photos_${this.authUser?.id || 'default'}`;
                },
                get weatherCacheKey() {
                    return 'gke_driver_weather_cache_v1';
                },
                get activeSchoolWeather() {
                    const sid = String(this.activeSchool?.school_id || '');
                    return sid ? (this.weatherBySchoolId[sid] || null) : null;
                },
                getStopWeather(schoolId) {
                    const sid = String(schoolId || '');
                    return sid ? (this.weatherBySchoolId[sid] || null) : null;
                },
                formatWeatherAge(fetchedAt) {
                    const ts = Number(fetchedAt || 0);
                    if (!ts) return 'just now';
                    const diffMin = Math.max(0, Math.floor((Date.now() - ts) / 60000));
                    if (diffMin < 1) return '<1m ago';
                    if (diffMin < 60) return `${diffMin}m ago`;
                    const hrs = Math.floor(diffMin / 60);
                    if (hrs < 24) return `${hrs}h ago`;
                    return `${Math.floor(hrs / 24)}d ago`;
                },
                makeDraftKey(stopOrSchool) {
                    const projectId = Number(stopOrSchool?.project_id || stopOrSchool?.projectId || 1);
                    const schoolId = String(stopOrSchool?.school_id || stopOrSchool?.school_db_id || stopOrSchool?.id || 'default');
                    return `${projectId}_${schoolId}`;
                },
                get activeDraftKey() {
                    const st = this.stops[this.activeStopIndex];
                    if (st) return this.makeDraftKey(st);
                    return this.makeDraftKey(this.activeSchool);
                },
                get activeStopKey() {
                    return this.activeDraftKey;
                },
                isValidPhotoDataUri(val) {
                    if (typeof val !== 'string') return false;
                    const trimmed = val.trim();
                    return /^data:image\/(jpeg|jpg|png|webp|gif);base64,[A-Za-z0-9+/=]{20,}$/i.test(trimmed);
                },
                getMissingRequiredPhotoCodes(deliveryArr, idArr) {
                    const reqDel = ['DEL-1', 'DEL-2', 'DEL-3', 'DEL-4'];
                    const reqId = ['ID-1', 'ID-2', 'ID-3'];
                    const validDel = new Set(
                        (Array.isArray(deliveryArr) ? deliveryArr : [])
                            .filter(s => this.isValidPhotoDataUri(s?.photoData || s?.dataUrl))
                            .map(s => String(s?.code || '').trim().toUpperCase())
                    );
                    const validId = new Set(
                        (Array.isArray(idArr) ? idArr : [])
                            .filter(s => this.isValidPhotoDataUri(s?.photoData || s?.dataUrl))
                            .map(s => String(s?.code || '').trim().toUpperCase())
                    );
                    return [
                        ...reqDel.filter(code => !validDel.has(code)),
                        ...reqId.filter(code => !validId.has(code))
                    ];
                },
                get activeDraftPhotoCount() {
                    const delCnt = this.deliverySlots.filter(s => this.isValidPhotoDataUri(s.photoData)).length;
                    const idCnt = this.idSlots.filter(s => this.isValidPhotoDataUri(s.photoData)).length;
                    return delCnt + idCnt;
                },
                get completedStops() {
                    return this.stops.filter(s => this.normalizeStatus(s.stop_status || s.delivery_status) === 'Done');
                },
                isStopQueuedOffline(stop) {
                    if (!stop) return false;
                    const stopDbId = String(stop.school_db_id || stop.id || '');
                    const stopSid = String(stop.school_id || '');
                    const stopDk = this.makeDraftKey(stop);
                    return (this.offlineQueue || []).some(q =>
                        (q.draftKey && q.draftKey === stopDk)
                        || (stopDbId && String(q.school_db_id || '') === stopDbId)
                        || (stopSid && String(q.school_id || '') === stopSid && Number(q.project_id || 1) === Number(stop.project_id || 1))
                    );
                },
                formatDeliveredAt(rawTs) {
                    if (!rawTs) return '';
                    const str = String(rawTs).trim();
                    const parsed = new Date(str.includes('T') ? str : str.replace(' ', 'T'));
                    if (Number.isNaN(parsed.getTime())) return str;
                    return parsed.toLocaleString('en-US', { month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' });
                },
                openCompletedStop(stop) {
                    if (!stop) return;
                    const idx = this.stops.findIndex(s =>
                        Number(s.school_db_id || s.id) === Number(stop.school_db_id || stop.id)
                        && String(s.school_id || '') === String(stop.school_id || '')
                    );
                    if (idx >= 0) {
                        this.viewingCompletedStop = true;
                        this.setActiveStop(this.stops[idx], idx);
                    }
                },
                setSyncConfirmation(schoolName, photoCount, hasSignature, extraCount = 0) {
                    const safeName = String(schoolName || 'Assigned School').trim();
                    const verifiedParts = [`${Number(photoCount || 0)}/7 Photos`];
                    if (hasSignature) verifiedParts.push('Signature');
                    const stamp = new Date().toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' });
                    this.syncConfirmationBanner = {
                        headline: `✓ Delivery Synced to HQ — ${safeName} (${verifiedParts.join(' + ')} Verified)`,
                        subtext: extraCount > 0
                            ? `+ ${extraCount} additional stop${extraCount === 1 ? '' : 's'} synced in this batch • Confirmed at ${stamp}`
                            : `Confirmed by GKE Server at ${stamp} • Draft cleared from local storage`
                    };
                },

                get hasFreshDeviceGps() {
                    const tenMinMs = 10 * 60 * 1000;
                    return this.gpsPermissionState !== 'denied'
                        && this.gpsPermissionState !== 'unavailable'
                        && this.gpsState.source === 'device_gps'
                        && Number.isFinite(this.gpsState.lat)
                        && Number.isFinite(this.gpsState.lng)
                        && (Date.now() - Number(this.gpsState.updatedAt || 0)) <= tenMinMs;
                },
                get gpsQualityTier() {
                    if (this.gpsPermissionState === 'denied' || this.gpsPermissionState === 'unavailable') {
                        return 'blocked';
                    }
                    if (this.hasFreshDeviceGps) {
                        if (Number.isFinite(this.gpsState.accuracy) && this.gpsState.accuracy > 50) {
                            return 'weak';
                        }
                        return 'live';
                    }
                    if (this.gpsState.source === 'cached_gps' && Number.isFinite(this.gpsState.lat)) {
                        return 'weak';
                    }
                    return 'weak';
                },
                get gpsPillText() {
                    if (this.gpsQualityTier === 'blocked') {
                        return 'GPS BLOCKED — Tap to Enable';
                    }
                    if (this.hasFreshDeviceGps) {
                        const acc = Number.isFinite(this.gpsState.accuracy) ? Math.round(this.gpsState.accuracy) : null;
                        if (acc !== null && acc > 50) return `GPS WEAK (±${acc}m)`;
                        return acc !== null ? `GPS LIVE (±${acc}m)` : 'GPS LIVE';
                    }
                    if (this.gpsState.source === 'cached_gps' && Number.isFinite(this.gpsState.lat)) {
                        const acc = Number.isFinite(this.gpsState.accuracy) ? ` ±${Math.round(this.gpsState.accuracy)}m` : '';
                        return `GPS WEAK (Cached${acc})`;
                    }
                    return 'GPS WEAK (Acquiring / School Pin Fallback)';
                },
                get gpsStatusLabel() {
                    return this.gpsPillText;
                },
                get gpsShortLabel() {
                    if (this.gpsQualityTier === 'blocked') return 'GPS BLOCKED — Tap to Enable';
                    if (this.hasFreshDeviceGps) {
                        const acc = Number.isFinite(this.gpsState.accuracy) ? Math.round(this.gpsState.accuracy) : null;
                        if (acc !== null && acc > 50) return `GPS WEAK (±${acc}m)`;
                        return acc !== null ? `GPS LIVE (±${acc}m)` : 'GPS LIVE';
                    }
                    if (this.gpsState.source === 'cached_gps' && Number.isFinite(this.gpsState.lat)) {
                        const acc = Number.isFinite(this.gpsState.accuracy) ? Math.round(this.gpsState.accuracy) : null;
                        return acc !== null ? `GPS WEAK (±${acc}m)` : 'GPS WEAK';
                    }
                    return 'SCHOOL PIN FALLBACK';
                },
                get gpsStatusBadgeClass() {
                    if (this.gpsQualityTier === 'blocked') {
                        return 'bg-rose-600 text-white';
                    }
                    if (this.gpsQualityTier === 'live') {
                        return 'bg-emerald-100 text-emerald-800';
                    }
                    return 'bg-amber-100 text-amber-900';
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
                get totalShiftCartons() { return this.stops.reduce((sum, s) => sum + Number(s.total_cartons || 0), 0); },
                get cartonsDeliveredCount() {
                    return this.stops.filter(s => this.normalizeStatus(s.stop_status || s.delivery_status) === 'Done')
                        .reduce((sum, s) => sum + Number(s.total_cartons || 0), 0);
                },
                get shiftPct() { return this.stops.length === 0 ? 0 : Math.round((this.completedStopsCount / this.stops.length) * 100); },
                get activeStopStatus() {
                    const st = this.stops[this.activeStopIndex];
                    return st ? (st.stop_status || st.delivery_status || 'Pending') : 'Pending';
                },
                get activeRegionGc() {
                    if (this.selectedRegionGcId && this.driverGroupChannels.length > 0) {
                        const picked = this.driverGroupChannels.find(c => Number(c.id) === Number(this.selectedRegionGcId));
                        if (picked) return picked;
                    }
                    return this.driverRegionGc || this.driverGroupChannels[0] || null;
                },
                get totalGroupUnread() {
                    if (this.driverGroupChannels.length > 0) {
                        return this.driverGroupChannels.reduce((sum, c) => sum + Number(c.unread_count || 0), 0);
                    }
                    return Number(this.driverRegionGc?.unread_count || 0);
                },
                get activeDriverChannelId() {
                    if (this.driverChatTab === 'direct') return this.driverCoordChannel?.channel_id || null;
                    return this.activeRegionGc?.id || null;
                },

                async init() {
                    this.selectedSlot = this.deliverySlots[0];
                    this.registerServiceWorker();

                    // 1. Load & migrate IndexedDB offline queue + per-stop draft photos + cached GPS + offline watermark logo
                    await this.initOfflineStorage();
                    this.preloadWatermarkLogo();
                    await this.initGpsPermissionWatcher();
                    this.startGeolocation();

                    // 2. Debounced reconnect handler (prevents duplicate sync bursts when signal flickers)
                    window.addEventListener('online', () => {
                        this.isOnline = true;
                        if (this.onlineDebounceTimer) clearTimeout(this.onlineDebounceTimer);
                        this.onlineDebounceTimer = setTimeout(async () => {
                            if (!this.isOnline) return;
                            this.showBanner('Back online — syncing queued deliveries & delay reports...', 'ok', 3500);
                            if (this.totalPendingSyncCount > 0) {
                                await this.syncNow(true);
                            }
                            await this.loadActiveRoute();
                            this.drawRouteMap();
                            this.fetchWeatherForStops(true);
                        }, 400);
                    });
                    window.addEventListener('offline', () => {
                        this.isOnline = false;
                        if (this.onlineDebounceTimer) {
                            clearTimeout(this.onlineDebounceTimer);
                            this.onlineDebounceTimer = null;
                        }
                        // Mark cached weather entries as offline fallback so UI shows age label immediately
                        for (const k of Object.keys(this.weatherBySchoolId)) {
                            if (this.weatherBySchoolId[k]) {
                                this.weatherBySchoolId[k] = { ...this.weatherBySchoolId[k], _offlineFallback: true };
                            }
                        }
                        this.showBanner('Device offline — stops, weather cache & photos saved locally.', 'warn', 4500);
                    });

                    // 3. Load assigned route (online with automatic offline IndexedDB fallback)
                    await this.loadActiveRoute();
                    await this.sendChatHeartbeat();
                    await this.loadDriverChatBootstrap();

                    // Auto-sync any leftover queued deliveries or delay reports if online at startup
                    if (this.isOnline && this.totalPendingSyncCount > 0) {
                        this.syncNow(true);
                    }

                    // 20-second online presence heartbeat so driver shows "Active Now" in Admin Portal
                    setInterval(() => this.sendChatHeartbeat(), 20000);
                    // 3-second real-time poll for messages & unread badges
                    setInterval(async () => {
                        if (!this.isOnline || this.sessionExpired) return;
                        await this.loadDriverChatBootstrap();
                        if (this.chatOpen) await this.loadChatMessages(false);
                    }, 3000);

                    this.$nextTick(() => { this.initMap(); safeCreateIcons(); });
                },

                registerServiceWorker() {
                    if (typeof navigator === 'undefined' || !('serviceWorker' in navigator)) return;
                    try {
                        navigator.serviceWorker.register('/sw.js', { scope: '/' }).catch(() => {});
                    } catch (_) {}
                },

                async preloadWatermarkLogo() {
                    const LOGO_CACHE_KEY = 'gke_clean_logo_data_uri_v2';
                    const loadFromSrc = (src) => {
                        if (!src || typeof Image === 'undefined') return;
                        try {
                            const im = new Image();
                            im.onload = () => { this.watermarkLogoImg = im; };
                            im.src = src;
                        } catch (_) {}
                    };

                    // 1. Hydrate instantly from IndexedDB / localStorage cache for zero-signal offline watermarking
                    try {
                        let cachedUri = await GkeDriverStore.getCache(LOGO_CACHE_KEY);
                        if (!cachedUri) {
                            try { cachedUri = localStorage.getItem(LOGO_CACHE_KEY); } catch (_) {}
                        }
                        if (cachedUri && String(cachedUri).startsWith('data:image/')) {
                            loadFromSrc(cachedUri);
                        }
                    } catch (_) {}

                    // 2. Refresh in background when online, downscaling to a crisp 192x192 PNG for lightweight offline caching
                    if (!this.isOnline) return;
                    try {
                        const res = await fetch('/images/cleangkelogo.png');
                        if (!res.ok) return;
                        const blob = await res.blob();
                        const objUrl = URL.createObjectURL(blob);
                        const compactUri = await new Promise((resolve) => {
                            const tmp = new Image();
                            tmp.onload = () => {
                                try {
                                    URL.revokeObjectURL(objUrl);
                                    const size = 192;
                                    const c = document.createElement('canvas');
                                    c.width = size;
                                    c.height = size;
                                    const cctx = c.getContext('2d');
                                    const sc = Math.max(size / (tmp.naturalWidth || size), size / (tmp.naturalHeight || size));
                                    const dw = (tmp.naturalWidth || size) * sc;
                                    const dh = (tmp.naturalHeight || size) * sc;
                                    cctx.drawImage(tmp, (size - dw) / 2, (size - dh) / 2, dw, dh);
                                    const uri = c.toDataURL('image/png');
                                    c.width = 1;
                                    c.height = 1;
                                    resolve(uri);
                                } catch (_) {
                                    resolve('');
                                }
                            };
                            tmp.onerror = () => { URL.revokeObjectURL(objUrl); resolve(''); };
                            tmp.src = objUrl;
                        });
                        if (compactUri && compactUri.startsWith('data:image/')) {
                            loadFromSrc(compactUri);
                            await GkeDriverStore.putCache(LOGO_CACHE_KEY, compactUri);
                            try { localStorage.setItem(LOGO_CACHE_KEY, compactUri); } catch (_) {}
                        }
                    } catch (_) {}
                },

                drawWatermark(ctx, targetW, targetH, coords) {
                    const unit = Math.min(targetW, targetH);
                    const pad = Math.round(unit * 0.03);

                    // Proportional GKE circular emblem (top-right) using preloaded cleangkelogo.png clipped cleanly into a circle (no solid background or dark square)
                    const radius = Math.max(30, Math.round(unit * 0.07));
                    const ex = targetW - radius - pad;
                    const ey = radius + pad;
                    const logoImg = this.watermarkLogoImg;
                    ctx.save();
                    if (logoImg && logoImg.complete && logoImg.naturalWidth > 0) {
                        ctx.beginPath();
                        ctx.arc(ex, ey, radius, 0, Math.PI * 2);
                        ctx.closePath();
                        ctx.clip();
                        const diam = radius * 2;
                        const imgScale = Math.max(diam / logoImg.naturalWidth, diam / logoImg.naturalHeight);
                        const drawW = logoImg.naturalWidth * imgScale;
                        const drawH = logoImg.naturalHeight * imgScale;
                        ctx.drawImage(logoImg, ex - drawW / 2, ey - drawH / 2, drawW, drawH);
                    } else {
                        ctx.beginPath();
                        ctx.arc(ex, ey, radius, 0, Math.PI * 2);
                        ctx.fillStyle = '#0e265c';
                        ctx.fill();
                        ctx.lineWidth = Math.max(2, Math.round(radius * 0.07));
                        ctx.strokeStyle = '#ffffff';
                        ctx.stroke();
                        ctx.fillStyle = '#ffffff';
                        ctx.textAlign = 'center';
                        ctx.font = `bold ${Math.round(radius * 0.36)}px sans-serif`;
                        ctx.fillText('GKE', ex, ey - Math.round(radius * 0.08));
                        ctx.font = `bold ${Math.max(7, Math.round(radius * 0.16))}px sans-serif`;
                        ctx.fillStyle = '#93c5fd';
                        ctx.fillText('TRUCKING', ex, ey + Math.round(radius * 0.22));
                    }
                    ctx.restore();

                    // Proportional Mini GPS Pin Box (bottom-left)
                    const boxW = Math.max(122, Math.round(targetW * 0.17));
                    const boxH = Math.round(boxW * 0.68);
                    const mx = pad;
                    const my = targetH - boxH - pad;
                    ctx.save();
                    ctx.fillStyle = 'rgba(255,255,255,0.93)';
                    ctx.fillRect(mx, my, boxW, boxH);
                    ctx.strokeStyle = coords.source === 'device_gps' ? '#047857' : '#b45309';
                    ctx.lineWidth = 2;
                    ctx.strokeRect(mx, my, boxW, boxH);
                    ctx.fillStyle = '#bfdbfe';
                    ctx.fillRect(mx + 4, my + 4, boxW - 8, boxH - 22);
                    ctx.fillStyle = coords.source === 'device_gps' ? '#16a34a' : '#ef4444';
                    ctx.beginPath();
                    ctx.arc(mx + boxW / 2, my + (boxH - 18) / 2, Math.max(4, Math.round(boxW * 0.045)), 0, Math.PI * 2);
                    ctx.fill();
                    ctx.fillStyle = '#0e265c';
                    ctx.font = `bold ${Math.max(8, Math.round(boxW * 0.068))}px sans-serif`;
                    ctx.textAlign = 'center';
                    ctx.fillText(`${coords.lat.toFixed(5)}, ${coords.lng.toFixed(5)}`, mx + boxW / 2, my + boxH - 6);
                    ctx.restore();

                    // Proportional Right-Aligned Metadata Watermark (bottom-right)
                    const fontSize = Math.max(13, Math.round(unit * 0.024));
                    const lineGap = Math.round(fontSize * 1.28);
                    const nowStr = new Date().toLocaleString('en-US', { month: '2-digit', day: '2-digit', year: '2-digit', hour: 'numeric', minute: '2-digit' });
                    const altStr = `${Math.round(coords.altitude * 10) / 10}msnm`;
                    const isLiveGps = coords.source === 'device_gps';
                    const accSuffix = isLiveGps && Number.isFinite(coords.accuracy) ? ` (±${Math.round(coords.accuracy)}m)` : '';
                    const sourceBadge = coords.sourceLabel || (isLiveGps ? `Device GPS${accSuffix}` : 'School Pin Fallback');
                    const coordLine = `${coords.lat.toFixed(5)}, ${coords.lng.toFixed(5)}${accSuffix}`;
                    const locParts = [
                        `${this.activeSchool.municipality}${this.activeSchool.province ? ', ' + this.activeSchool.province : ''}`.trim(),
                        this.activeSchool.region || ''
                    ].filter(Boolean).join(' • ');
                    const lines = [
                        `[${this.activeSchool.projectCode || 'SME2'}] ${this.activeSchool.school_id} • ${this.activeSchool.name}`.slice(0, 56),
                        `${nowStr} • ${sourceBadge}`,
                        `GPS: ${coordLine}`,
                        locParts,
                        `Alt: ${altStr} • ${this.activeSchool.truckPlate || 'GKE'}`
                    ].filter(Boolean);

                    ctx.save();
                    ctx.textAlign = 'right';
                    ctx.font = `bold ${fontSize}px sans-serif`;
                    const maxTextW = targetW - (mx + boxW + pad * 2);
                    let y = targetH - pad - (lines.length - 1) * lineGap;
                    lines.forEach(line => {
                        ctx.strokeStyle = 'rgba(0,0,0,0.88)';
                        ctx.lineWidth = Math.max(3, Math.round(fontSize * 0.22));
                        ctx.strokeText(line, targetW - pad, y, Math.max(160, maxTextW));
                        ctx.fillStyle = '#ffffff';
                        ctx.fillText(line, targetW - pad, y, Math.max(160, maxTextW));
                        y += lineGap;
                    });
                    ctx.restore();
                },

                async initOfflineStorage() {
                    // Migrate any legacy localStorage queue items into IndexedDB and free localStorage
                    try {
                        const legacyRaw = localStorage.getItem('gke_driver_queue');
                        if (legacyRaw) {
                            const legacyItems = JSON.parse(legacyRaw);
                            if (Array.isArray(legacyItems)) {
                                for (const item of legacyItems) {
                                    await GkeDriverStore.addQueueItem(item);
                                }
                            }
                            localStorage.removeItem('gke_driver_queue');
                        }
                    } catch (_) {}

                    this.offlineQueue = await GkeDriverStore.getQueue();
                    this.pendingDelays = await GkeDriverStore.getPendingDelays();

                    // Restore per-stop in-progress drafts from IndexedDB `draft_pods` store (keyed by `${projectId}_${schoolId}`)
                    await this.hydrateDraftPodsFromStore();

                    // One-time legacy migration from old kv_cache stopPhotosMap into draft_pods if present
                    const legacyDrafts = await GkeDriverStore.getCache(this.draftPhotosCacheKey);
                    if (legacyDrafts && typeof legacyDrafts === 'object' && Object.keys(legacyDrafts).length > 0) {
                        this.stopPhotosMap = { ...legacyDrafts, ...this.stopPhotosMap };
                    }

                    // Restore per-school cached weather forecasts from IndexedDB or localStorage
                    let savedWeather = await GkeDriverStore.getCache(this.weatherCacheKey);
                    if (!savedWeather) {
                        try {
                            const rawW = localStorage.getItem(this.weatherCacheKey);
                            if (rawW) savedWeather = JSON.parse(rawW);
                        } catch (_) {}
                    }
                    if (savedWeather && typeof savedWeather === 'object') {
                        const hydrated = {};
                        for (const [sid, entry] of Object.entries(savedWeather)) {
                            if (entry && typeof entry === 'object') {
                                hydrated[sid] = { ...entry, _offlineFallback: !this.isOnline };
                            }
                        }
                        this.weatherBySchoolId = hydrated;
                    }

                    // Restore cached last-known GPS (from IndexedDB or tiny localStorage fallback)
                    let cachedGps = await GkeDriverStore.getCache('last_known_gps');
                    if (!cachedGps) {
                        try {
                            const rawGps = localStorage.getItem('gke_driver_last_gps');
                            if (rawGps) cachedGps = JSON.parse(rawGps);
                        } catch (_) {}
                    }
                    if (cachedGps && Number.isFinite(Number(cachedGps.lat)) && Number.isFinite(Number(cachedGps.lng))) {
                        this.gpsState = {
                            lat: Number(cachedGps.lat),
                            lng: Number(cachedGps.lng),
                            altitude: Number.isFinite(Number(cachedGps.altitude)) ? Number(cachedGps.altitude) : null,
                            accuracy: Number.isFinite(Number(cachedGps.accuracy)) ? Number(cachedGps.accuracy) : null,
                            source: 'cached_gps',
                            updatedAt: Number(cachedGps.updatedAt || Date.now())
                        };
                    }
                },

                async initGpsPermissionWatcher() {
                    if (typeof navigator === 'undefined' || !('geolocation' in navigator)) {
                        this.gpsPermissionState = 'unavailable';
                        this.gpsErrorMessage = 'Geolocation is not supported on this browser/device.';
                        return;
                    }
                    if (!navigator.permissions || typeof navigator.permissions.query !== 'function') {
                        return;
                    }
                    try {
                        const status = await navigator.permissions.query({ name: 'geolocation' });
                        if (status && status.state) {
                            this.gpsPermissionState = status.state;
                            if (status.state === 'denied') {
                                this.gpsErrorMessage = 'Location access is blocked in browser settings.';
                            }
                            status.onchange = () => {
                                this.gpsPermissionState = status.state;
                                if (status.state === 'granted') {
                                    this.gpsErrorMessage = '';
                                    this.gpsHelpSheetOpen = false;
                                    this.startGeolocation(true);
                                } else if (status.state === 'denied') {
                                    this.gpsErrorMessage = 'Location access is blocked in browser settings.';
                                }
                            };
                        }
                    } catch (_) {
                        // Fallback cleanly for browsers (e.g., iOS Safari versions) without Permissions API geolocation support
                    }
                },

                openGpsHelpSheet() {
                    this.gpsHelpSheetOpen = true;
                    this.$nextTick(() => safeCreateIcons());
                },

                handleGpsPillClick() {
                    if (this.gpsQualityTier === 'blocked') {
                        this.openGpsHelpSheet();
                    } else {
                        this.refreshDeviceGps();
                    }
                },

                applyGpsPosition(pos) {
                    const c = pos?.coords;
                    if (!c || !Number.isFinite(c.latitude) || !Number.isFinite(c.longitude)) return false;
                    this.gpsPermissionState = 'granted';
                    this.gpsErrorMessage = '';
                    this.gpsHelpSheetOpen = false;
                    this.gpsState = {
                        lat: c.latitude,
                        lng: c.longitude,
                        altitude: Number.isFinite(c.altitude) ? c.altitude : null,
                        accuracy: Number.isFinite(c.accuracy) ? c.accuracy : null,
                        source: 'device_gps',
                        updatedAt: Date.now()
                    };
                    const persist = {
                        lat: this.gpsState.lat,
                        lng: this.gpsState.lng,
                        altitude: this.gpsState.altitude,
                        accuracy: this.gpsState.accuracy,
                        updatedAt: this.gpsState.updatedAt
                    };
                    try { localStorage.setItem('gke_driver_last_gps', JSON.stringify(persist)); } catch (_) {}
                    GkeDriverStore.putCache('last_known_gps', persist);
                    return true;
                },

                handleGpsError(err) {
                    const code = Number(err?.code || 0);
                    if (code === 1) {
                        this.gpsPermissionState = 'denied';
                        this.gpsErrorMessage = err?.message || 'Location permission was denied by the browser.';
                    } else if (code === 2) {
                        this.gpsErrorMessage = 'GPS position unavailable — move outdoors with clear sky view.';
                    } else if (code === 3) {
                        this.gpsErrorMessage = 'High-accuracy GPS fix timed out — tap Refresh GPS to retry.';
                    }
                    if (this.gpsState.source === 'device_gps' && Number.isFinite(this.gpsState.lat)) {
                        this.gpsState.source = 'cached_gps';
                    }
                },

                startGeolocation(forceRestart = false) {
                    if (typeof navigator === 'undefined' || !('geolocation' in navigator)) {
                        this.gpsPermissionState = 'unavailable';
                        this.gpsErrorMessage = 'Geolocation is not supported on this device.';
                        return;
                    }
                    const onPos = (pos) => this.applyGpsPosition(pos);
                    const onErr = (err) => this.handleGpsError(err);
                    const opts = { enableHighAccuracy: true, timeout: 10000, maximumAge: 5000 };
                    try {
                        if (forceRestart && this.gpsWatchId !== null) {
                            try { navigator.geolocation.clearWatch(this.gpsWatchId); } catch (_) {}
                            this.gpsWatchId = null;
                        }
                        navigator.geolocation.getCurrentPosition(onPos, onErr, opts);
                        if (this.gpsWatchId === null) {
                            this.gpsWatchId = navigator.geolocation.watchPosition(onPos, onErr, opts);
                        }
                    } catch (_) {}
                },

                requestGpsAccess() {
                    if (typeof navigator === 'undefined' || !('geolocation' in navigator)) {
                        this.gpsPermissionState = 'unavailable';
                        this.gpsErrorMessage = 'Geolocation is not supported by this browser.';
                        this.showBanner('Device GPS not supported — watermarks will use School Pin Fallback.', 'warn', 4000);
                        return;
                    }
                    this.gpsRefreshing = true;
                    navigator.geolocation.getCurrentPosition(
                        (pos) => {
                            this.gpsRefreshing = false;
                            this.applyGpsPosition(pos);
                            this.startGeolocation(true);
                            const acc = Number.isFinite(pos?.coords?.accuracy) ? Math.round(pos.coords.accuracy) : null;
                            const label = acc !== null && acc > 50 ? `GPS WEAK (±${acc}m)` : (acc !== null ? `GPS LIVE (±${acc}m)` : 'GPS LIVE');
                            this.showBanner(`${label} locked — photo watermarks will stamp Device GPS.`, acc !== null && acc > 50 ? 'warn' : 'ok', 3500);
                        },
                        (err) => {
                            this.gpsRefreshing = false;
                            this.handleGpsError(err);
                            if (Number(err?.code || 0) === 1) {
                                this.openGpsHelpSheet();
                                this.showBanner('Location permission blocked — follow the Chrome/Android steps to enable GPS.', 'error', 5000);
                            } else {
                                this.showBanner(this.gpsErrorMessage || 'Could not acquire GPS fix — tap Refresh GPS outdoors.', 'warn', 4000);
                            }
                        },
                        { enableHighAccuracy: true, timeout: 10000, maximumAge: 0 }
                    );
                },

                refreshDeviceGps() {
                    if (typeof navigator === 'undefined' || !('geolocation' in navigator)) {
                        this.gpsPermissionState = 'unavailable';
                        this.openGpsHelpSheet();
                        this.showBanner('Device GPS not supported — using School Pin Fallback.', 'warn', 3500);
                        return;
                    }
                    this.gpsRefreshing = true;
                    navigator.geolocation.getCurrentPosition(
                        (pos) => {
                            this.gpsRefreshing = false;
                            this.applyGpsPosition(pos);
                            if (this.gpsWatchId === null) this.startGeolocation(false);
                            const acc = Number.isFinite(pos?.coords?.accuracy) ? Math.round(pos.coords.accuracy) : null;
                            if (acc !== null && acc > 50) {
                                this.showBanner(`GPS WEAK (±${acc}m) — move closer to open sky and tap Refresh GPS.`, 'warn', 3500);
                            } else {
                                this.showBanner(`GPS LIVE${acc !== null ? ` (±${acc}m)` : ''} locked.`, 'ok', 2800);
                            }
                        },
                        (err) => {
                            this.gpsRefreshing = false;
                            this.handleGpsError(err);
                            if (Number(err?.code || 0) === 1) {
                                this.openGpsHelpSheet();
                                this.showBanner('GPS BLOCKED — allow Location access to stamp live Device GPS.', 'error', 4500);
                            } else {
                                this.showBanner(
                                    this.gpsErrorMessage || 'GPS unavailable — watermarks will stamp School Pin Fallback.',
                                    'warn',
                                    3500
                                );
                            }
                        },
                        { enableHighAccuracy: true, timeout: 10000, maximumAge: 5000 }
                    );
                },

                resolveCaptureCoords() {
                    if (this.hasFreshDeviceGps) {
                        const acc = Number.isFinite(this.gpsState.accuracy) ? Math.round(this.gpsState.accuracy) : null;
                        const label = acc !== null ? `Device GPS (±${acc}m)` : 'Device GPS';
                        return {
                            lat: this.gpsState.lat,
                            lng: this.gpsState.lng,
                            altitude: Number.isFinite(this.gpsState.altitude) ? this.gpsState.altitude : (parseFloat(this.activeSchool.altitude) || 0),
                            accuracy: this.gpsState.accuracy,
                            source: 'device_gps',
                            sourceLabel: label,
                            tag: label
                        };
                    }
                    return {
                        lat: Number(this.activeSchool.lat || 10.3157),
                        lng: Number(this.activeSchool.lng || 123.8854),
                        altitude: parseFloat(this.activeSchool.altitude) || 0,
                        accuracy: null,
                        source: 'school_pin',
                        sourceLabel: 'School Pin Fallback',
                        tag: 'School Pin Fallback'
                    };
                },

                cleanPhone(num) { return String(num || '').replace(/[^+\d]/g, ''); },

                async persistOfflineRouteCache() {
                    const snapshot = {
                        stops: this.stops,
                        coordinator: this.coordinator,
                        cachedAt: Date.now()
                    };
                    await GkeDriverStore.putCache(this.routeCacheKey, snapshot);
                    try { localStorage.setItem(this.routeCacheKey, JSON.stringify(snapshot)); } catch (_) {}
                },

                async hydrateDraftPodsFromStore() {
                    const allDrafts = await GkeDriverStore.getAllDraftPods();
                    const nextMap = { ...(this.draftPodsByKey || {}) };
                    for (const rec of allDrafts) {
                        if (!rec || !rec.draftKey) continue;
                        nextMap[String(rec.draftKey)] = {
                            draftKey: String(rec.draftKey),
                            project_id: Number(rec.project_id || 1),
                            school_id: String(rec.school_id || ''),
                            school_db_id: rec.school_db_id || null,
                            delivery: { ...(rec.delivery || {}) },
                            id: { ...(rec.id || {}) },
                            receiver: {
                                name: String(rec.receiver?.name || ''),
                                position: String(rec.receiver?.position || ''),
                                contact: String(rec.receiver?.contact || '')
                            },
                            signatureData: rec.signatureData || null,
                            updatedAt: Number(rec.updatedAt || Date.now())
                        };
                    }
                    this.draftPodsByKey = nextMap;
                    return nextMap;
                },

                resolveDraftForStop(stop) {
                    const dk = this.makeDraftKey(stop);
                    if (this.draftPodsByKey[dk]) return this.draftPodsByKey[dk];
                    // Fallback: check legacy stopPhotosMap keyed by school_db_id or school_id
                    const legacyKeys = [
                        dk,
                        String(stop?.school_db_id || ''),
                        String(stop?.id || ''),
                        String(stop?.school_id || '')
                    ].filter(Boolean);
                    for (const lk of legacyKeys) {
                        if (this.stopPhotosMap && this.stopPhotosMap[lk]) {
                            const legacy = this.stopPhotosMap[lk];
                            return {
                                draftKey: dk,
                                project_id: Number(stop?.project_id || 1),
                                school_id: String(stop?.school_id || ''),
                                school_db_id: stop?.school_db_id || stop?.id || null,
                                delivery: { ...(legacy.delivery || {}) },
                                id: { ...(legacy.id || {}) },
                                receiver: { name: '', position: '', contact: '' },
                                signatureData: null
                            };
                        }
                    }
                    return null;
                },

                pickPreservedStopIndex(nextStops, prevDraftKey, prevSchoolDbId) {
                    if (!Array.isArray(nextStops) || nextStops.length === 0) return -1;
                    if (prevDraftKey) {
                        const byDraft = nextStops.findIndex(s => this.makeDraftKey(s) === prevDraftKey);
                        if (byDraft >= 0) return byDraft;
                    }
                    if (prevSchoolDbId) {
                        const byDbId = nextStops.findIndex(s => Number(s.school_db_id || s.id) === Number(prevSchoolDbId));
                        if (byDbId >= 0) return byDbId;
                    }
                    const firstRemaining = nextStops.findIndex(s => this.normalizeStatus(s.stop_status || s.delivery_status) !== 'Done');
                    if (firstRemaining >= 0) return firstRemaining;
                    return Math.min(Math.max(0, this.activeStopIndex), nextStops.length - 1);
                },

                async restoreOfflineRouteCache() {
                    await this.hydrateDraftPodsFromStore();
                    const prevDraftKey = this.stops[this.activeStopIndex] ? this.makeDraftKey(this.stops[this.activeStopIndex]) : '';
                    const prevDbId = this.stops[this.activeStopIndex]?.school_db_id || this.stops[this.activeStopIndex]?.id || null;
                    let cached = await GkeDriverStore.getCache(this.routeCacheKey);
                    if (!cached) {
                        try {
                            const raw = localStorage.getItem(this.routeCacheKey);
                            if (raw) cached = JSON.parse(raw);
                        } catch (_) {}
                    }
                    if (cached && Array.isArray(cached.stops) && cached.stops.length > 0) {
                        if (cached.coordinator) this.coordinator = cached.coordinator;
                        this.stops = cached.stops;
                        const safeIdx = this.pickPreservedStopIndex(this.stops, prevDraftKey, prevDbId);
                        if (safeIdx >= 0) this.setActiveStop(this.stops[safeIdx], safeIdx);
                        return true;
                    }
                    return false;
                },

                async persistWeatherCache() {
                    const clean = {};
                    for (const [sid, entry] of Object.entries(this.weatherBySchoolId || {})) {
                        if (!entry) continue;
                        const { _offlineFallback, ...storable } = entry;
                        clean[sid] = storable;
                    }
                    await GkeDriverStore.putCache(this.weatherCacheKey, clean);
                    try { localStorage.setItem(this.weatherCacheKey, JSON.stringify(clean)); } catch (_) {}
                },

                async fetchWeatherForStop(stop, force = false) {
                    if (!stop || !stop.school_id) return;
                    const sid = String(stop.school_id);
                    const lat = Number(stop.latitude ?? stop.lat);
                    const lng = Number(stop.longitude ?? stop.lng);
                    if (!Number.isFinite(lat) || !Number.isFinite(lng)) return;

                    const existing = this.weatherBySchoolId[sid];
                    if (!this.isOnline) {
                        if (existing) {
                            this.weatherBySchoolId = {
                                ...this.weatherBySchoolId,
                                [sid]: { ...existing, _offlineFallback: true }
                            };
                        }
                        return;
                    }
                    if (!force && existing && existing.fetchedAt && (Date.now() - Number(existing.fetchedAt)) < 15 * 60 * 1000 && !existing._offlineFallback) {
                        return;
                    }

                    this.weatherLoading = true;
                    try {
                        const res = await fetch(`/api/v1/weather?lat=${encodeURIComponent(lat)}&lng=${encodeURIComponent(lng)}`);
                        if (res.ok) {
                            const data = await res.json();
                            this.weatherBySchoolId = {
                                ...this.weatherBySchoolId,
                                [sid]: { ...data, school_id: sid, fetchedAt: Date.now(), _offlineFallback: false }
                            };
                            await this.persistWeatherCache();
                        } else if (existing) {
                            this.weatherBySchoolId = {
                                ...this.weatherBySchoolId,
                                [sid]: { ...existing, _offlineFallback: true }
                            };
                        }
                    } catch (_) {
                        if (existing) {
                            this.weatherBySchoolId = {
                                ...this.weatherBySchoolId,
                                [sid]: { ...existing, _offlineFallback: true }
                            };
                        }
                    } finally {
                        this.weatherLoading = false;
                    }
                },

                async fetchWeatherForStops(force = false) {
                    if (!Array.isArray(this.stops) || this.stops.length === 0) return;
                    if (!this.isOnline) {
                        const updated = { ...this.weatherBySchoolId };
                        for (const s of this.stops) {
                            const sid = String(s.school_id || '');
                            if (sid && updated[sid]) updated[sid] = { ...updated[sid], _offlineFallback: true };
                        }
                        this.weatherBySchoolId = updated;
                        return;
                    }

                    this.weatherLoading = true;
                    const byCoordKey = new Map();
                    try {
                        for (const s of this.stops) {
                            const sid = String(s.school_id || '');
                            const lat = Number(s.latitude);
                            const lng = Number(s.longitude);
                            if (!sid || !Number.isFinite(lat) || !Number.isFinite(lng)) continue;
                            const existing = this.weatherBySchoolId[sid];
                            if (!force && existing && existing.fetchedAt && (Date.now() - Number(existing.fetchedAt)) < 15 * 60 * 1000 && !existing._offlineFallback) {
                                continue;
                            }
                            const coordKey = `${lat.toFixed(2)},${lng.toFixed(2)}`;
                            if (!byCoordKey.has(coordKey)) byCoordKey.set(coordKey, { lat, lng, sids: [] });
                            byCoordKey.get(coordKey).sids.push(sid);
                        }

                        const updated = { ...this.weatherBySchoolId };
                        let changed = false;
                        await Promise.all([...byCoordKey.values()].map(async (group) => {
                            try {
                                const res = await fetch(`/api/v1/weather?lat=${encodeURIComponent(group.lat)}&lng=${encodeURIComponent(group.lng)}`);
                                if (!res.ok) throw new Error('weather fetch failed');
                                const data = await res.json();
                                const nowMs = Date.now();
                                for (const sid of group.sids) {
                                    updated[sid] = { ...data, school_id: sid, fetchedAt: nowMs, _offlineFallback: false };
                                    changed = true;
                                }
                            } catch (_) {
                                for (const sid of group.sids) {
                                    if (updated[sid]) updated[sid] = { ...updated[sid], _offlineFallback: true };
                                }
                            }
                        }));
                        this.weatherBySchoolId = updated;
                        if (changed) await this.persistWeatherCache();
                    } finally {
                        this.weatherLoading = false;
                    }
                },

                async loadActiveRoute() {
                    // Always merge persisted draft_pods from IndexedDB so online/offline toggles NEVER wipe in-progress photos or signature
                    await this.hydrateDraftPodsFromStore();
                    const prevStop = this.stops[this.activeStopIndex] || null;
                    const prevDraftKey = prevStop ? this.makeDraftKey(prevStop) : '';
                    const prevDbId = prevStop?.school_db_id || prevStop?.id || null;

                    if (this.isOnline) {
                        try {
                            const drvParam = this.authUser?.role === 'Field Driver' ? `?driver_id=${this.authUser.id}` : '';
                            const res = await fetch('/api/v1/routes/active' + drvParam);
                            if (res.status === 401 || res.status === 403) {
                                this.sessionExpired = true;
                            } else if (res.ok) {
                                this.sessionExpired = false;
                                const data = await res.json();
                                if (data.coordinator) this.coordinator = data.coordinator;
                                if (data.stops && data.stops.length > 0) {
                                    // Preserve locally completed offline statuses & pending delays still sitting in IndexedDB
                                    const queuedByKey = new Map();
                                    for (const q of this.offlineQueue) {
                                        if (q.draftKey) queuedByKey.set(String(q.draftKey), q);
                                        if (q.school_db_id) queuedByKey.set(`db:${q.school_db_id}`, q);
                                        if (q.school_id) queuedByKey.set(`sid:${q.school_id}`, q);
                                    }
                                    const delayBySchool = new Map();
                                    for (const d of this.pendingDelays) {
                                        const dk = String(d.school_db_id || d.school_id || '');
                                        if (dk) delayBySchool.set(dk, d);
                                    }
                                    this.stops = data.stops.map(s => {
                                        const k = String(s.school_db_id || s.id || s.school_id);
                                        const sidStr = String(s.school_id || '');
                                        const sDraftKey = this.makeDraftKey(s);
                                        let next = s;
                                        const queuedMatch = queuedByKey.get(sDraftKey) || queuedByKey.get(`db:${k}`) || queuedByKey.get(`sid:${sidStr}`);
                                        if (queuedMatch) {
                                            const qPhotos = (queuedMatch.delivery_photos?.length || 0) + (queuedMatch.id_photos?.length || 0);
                                            next = {
                                                ...next,
                                                stop_status: 'Done',
                                                delivery_status: 'Done',
                                                delivered_at: queuedMatch.delivered_at || queuedMatch.date_received || next.delivered_at || '',
                                                delivery_recipient_name: queuedMatch.recipient_name || next.delivery_recipient_name || next.received_by || '',
                                                photos_count: Math.max(Number(next.photos_count || 0), qPhotos),
                                                has_signature: Boolean(next.has_signature || queuedMatch.signature_data)
                                            };
                                        }
                                        const pendingD = delayBySchool.get(k) || delayBySchool.get(sidStr);
                                        if (pendingD) {
                                            next = {
                                                ...next,
                                                stop_status: this.normalizeStatus(next.stop_status || next.delivery_status) === 'Done' ? 'Done' : 'Delayed',
                                                latest_delay: {
                                                    category: pendingD.category,
                                                    notes: pendingD.notes,
                                                    reported_at: pendingD.reported_at
                                                }
                                            };
                                        }
                                        return next;
                                    });
                                    await this.persistOfflineRouteCache();
                                    const safeIdx = this.pickPreservedStopIndex(this.stops, prevDraftKey, prevDbId);
                                    if (safeIdx >= 0) this.setActiveStop(this.stops[safeIdx], safeIdx);
                                    this.fetchWeatherForStops(false);
                                    return;
                                }
                            }
                        } catch (_) {}
                    }
                    // Offline or server unreachable: restore cached assigned stops from IndexedDB
                    const restored = await this.restoreOfflineRouteCache();
                    if (restored) {
                        this.fetchWeatherForStops(false);
                    }
                    if (restored && !this.isOnline) {
                        this.showBanner(`Loaded ${this.stops.length} cached stop(s) for offline mode.`, 'warn', 3500);
                    }
                },

                loadSlotsForStop(stopOrKey) {
                    const stop = (stopOrKey && typeof stopOrKey === 'object')
                        ? stopOrKey
                        : (this.stops[this.activeStopIndex] || this.activeSchool);
                    const entry = this.resolveDraftForStop(stop) || { delivery: {}, id: {}, receiver: null, signatureData: null };
                    this.deliverySlots = buildSlotsFromSaved(DELIVERY_SLOT_TEMPLATES, entry.delivery || {});
                    this.idSlots = buildSlotsFromSaved(ID_SLOT_TEMPLATES, entry.id || {});
                    const activeList = this.currentSection === 'B' ? this.idSlots : this.deliverySlots;
                    const prevCode = this.selectedSlot?.code;
                    this.selectedSlot = activeList.find(s => s.code === prevCode) || activeList[0];

                    // Merge saved draft receiver details & signature (or default to school contact info if no draft edit yet)
                    this.receiverDraft = {
                        name: String(entry.receiver?.name || stop?.delivery_recipient_name || stop?.received_by || stop?.contact_person || '').trim(),
                        position: String(entry.receiver?.position || stop?.received_position || stop?.contact_position || '').trim(),
                        contact: String(entry.receiver?.contact || stop?.received_contact || stop?.contact_number || '').trim()
                    };
                    this.signatureData = entry.signatureData || null;
                    if (typeof this.$nextTick === 'function') {
                        this.$nextTick(() => this.renderSignatureToCanvas());
                    } else {
                        this.renderSignatureToCanvas();
                    }
                },

                async persistActiveStopDraft() {
                    const stop = this.stops[this.activeStopIndex] || this.activeSchool;
                    const draftKey = this.makeDraftKey(stop);
                    const deliveryMap = {};
                    for (const s of this.deliverySlots) {
                        if (s.photoData) {
                            deliveryMap[s.code] = {
                                photoData: s.photoData,
                                capture_lat: s.capture_lat,
                                capture_lng: s.capture_lng,
                                altitude_msnm: s.altitude_msnm,
                                gps_source: s.gps_source,
                                captured_at: s.captured_at,
                                original_sha256: s.original_sha256 || null,
                                watermarked_sha256: s.watermarked_sha256 || null
                            };
                        }
                    }
                    const idMap = {};
                    for (const s of this.idSlots) {
                        if (s.photoData) {
                            idMap[s.code] = {
                                photoData: s.photoData,
                                capture_lat: s.capture_lat,
                                capture_lng: s.capture_lng,
                                altitude_msnm: s.altitude_msnm,
                                gps_source: s.gps_source,
                                captured_at: s.captured_at,
                                original_sha256: s.original_sha256 || null,
                                watermarked_sha256: s.watermarked_sha256 || null
                            };
                        }
                    }
                    const record = {
                        draftKey,
                        project_id: Number(stop?.project_id || stop?.projectId || 1),
                        school_id: String(stop?.school_id || ''),
                        school_db_id: stop?.school_db_id || stop?.id || null,
                        delivery: deliveryMap,
                        id: idMap,
                        receiver: {
                            name: String(this.receiverDraft?.name || ''),
                            position: String(this.receiverDraft?.position || ''),
                            contact: String(this.receiverDraft?.contact || '')
                        },
                        signatureData: this.signatureData || null,
                        updatedAt: Date.now()
                    };
                    this.draftPodsByKey = { ...this.draftPodsByKey, [draftKey]: record };
                    await GkeDriverStore.putDraftPod(record);
                    return record;
                },

                async saveCurrentSlotToStopMap(slotObj) {
                    // Ensure the captured slot is reflected in its slot list and immediately persisted to IndexedDB `draft_pods`
                    const list = slotObj.code.startsWith('ID-') ? this.idSlots : this.deliverySlots;
                    const target = list.find(s => s.code === slotObj.code);
                    if (target && target !== slotObj) {
                        target.photoData = slotObj.photoData;
                        target.capture_lat = slotObj.capture_lat;
                        target.capture_lng = slotObj.capture_lng;
                        target.altitude_msnm = slotObj.altitude_msnm;
                        target.gps_source = slotObj.gps_source;
                        target.captured_at = slotObj.captured_at;
                        target.original_sha256 = slotObj.original_sha256 || null;
                        target.watermarked_sha256 = slotObj.watermarked_sha256 || null;
                    }
                    await this.persistActiveStopDraft();
                },

                getSignatureCanvasPoint(evt) {
                    const canvas = typeof document !== 'undefined' ? document.getElementById('signatureCanvas') : null;
                    if (!canvas) return null;
                    const rect = canvas.getBoundingClientRect();
                    if (!rect.width || !rect.height) return null;
                    const scaleX = canvas.width / rect.width;
                    const scaleY = canvas.height / rect.height;
                    return {
                        x: (evt.clientX - rect.left) * scaleX,
                        y: (evt.clientY - rect.top) * scaleY
                    };
                },

                startSignature(evt) {
                    const canvas = typeof document !== 'undefined' ? document.getElementById('signatureCanvas') : null;
                    if (!canvas) return;
                    const pt = this.getSignatureCanvasPoint(evt);
                    if (!pt) return;
                    const ctx = canvas.getContext('2d');
                    if (!ctx) return;
                    try { canvas.setPointerCapture?.(evt.pointerId); } catch (_) {}
                    this.isDrawingSignature = true;
                    ctx.strokeStyle = '#0f172a';
                    ctx.lineWidth = 2.4;
                    ctx.lineCap = 'round';
                    ctx.lineJoin = 'round';
                    ctx.beginPath();
                    ctx.moveTo(pt.x, pt.y);
                },

                moveSignature(evt) {
                    if (!this.isDrawingSignature) return;
                    const canvas = typeof document !== 'undefined' ? document.getElementById('signatureCanvas') : null;
                    if (!canvas) return;
                    const pt = this.getSignatureCanvasPoint(evt);
                    if (!pt) return;
                    const ctx = canvas.getContext('2d');
                    if (!ctx) return;
                    ctx.lineTo(pt.x, pt.y);
                    ctx.stroke();
                },

                async endSignature() {
                    if (!this.isDrawingSignature) return;
                    this.isDrawingSignature = false;
                    const canvas = typeof document !== 'undefined' ? document.getElementById('signatureCanvas') : null;
                    if (!canvas) return;
                    try {
                        this.signatureData = canvas.toDataURL('image/png');
                        await this.persistActiveStopDraft();
                    } catch (_) {}
                },

                async clearSignature() {
                    this.signatureData = null;
                    const canvas = typeof document !== 'undefined' ? document.getElementById('signatureCanvas') : null;
                    if (canvas) {
                        const ctx = canvas.getContext('2d');
                        if (ctx) ctx.clearRect(0, 0, canvas.width, canvas.height);
                    }
                    await this.persistActiveStopDraft();
                },

                renderSignatureToCanvas() {
                    const canvas = typeof document !== 'undefined' ? document.getElementById('signatureCanvas') : null;
                    if (!canvas) return;
                    const ctx = canvas.getContext('2d');
                    if (!ctx) return;
                    ctx.clearRect(0, 0, canvas.width, canvas.height);
                    if (this.signatureData && typeof Image !== 'undefined') {
                        const img = new Image();
                        img.onload = () => {
                            try {
                                ctx.clearRect(0, 0, canvas.width, canvas.height);
                                ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
                            } catch (_) {}
                        };
                        img.src = this.signatureData;
                    }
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
                        address: stop.complete_address || `${stop.municipality || ''}, ${stop.division || ''}`,
                        municipality: stop.municipality || '',
                        province: stop.division || '',
                        region: stop.region || '',
                        altitude: (stop.altitude_m || 0) + 'msnm',
                        contractNo: stop.contract_no || stop.project_contract_no || '',
                        lotNo: stop.assigned_lots_label || stop.lot_no || 'NO LOTS ASSIGNED',
                        lotAllocations: (stop.lot_allocations && typeof stop.lot_allocations === 'object') ? stop.lot_allocations : {},
                        cartons: Number(stop.total_cartons || 0),
                        consignor: stop.project_client || "METRO MOBILIA CORPORATION'S",
                        truckPlate: this.authUser?.truck_plate || 'GKE Truck',
                        contact_person: String(stop.received_by || stop.contact_person || '').trim(),
                        contact_position: String(stop.received_position || stop.contact_position || '').trim(),
                        contact_number: String(stop.received_contact || stop.contact_number || '').trim(),
                        lat: Number(stop.latitude || 10.3157),
                        lng: Number(stop.longitude || 123.8854)
                    };
                    // Load ONLY this stop's isolated draft photos, receiver details & signature from IndexedDB `draft_pods`
                    this.loadSlotsForStop(stop);
                    this.fetchWeatherForStop(stop, false);
                    if (this.map && Number.isFinite(this.activeSchool.lat) && Number.isFinite(this.activeSchool.lng)) {
                        this.map.panTo([this.activeSchool.lat, this.activeSchool.lng]);
                    }
                },

                initMap() {
                    if (typeof L === 'undefined') return;
                    const el = document.getElementById('driverRouteMap');
                    if (!el) return;
                    this.map = L.map('driverRouteMap', { zoomControl: false }).setView([this.activeSchool.lat, this.activeSchool.lng], 10);
                    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19 }).addTo(this.map);
                    this.routeLayer = L.layerGroup().addTo(this.map);
                    this.drawRouteMap();
                },

                async drawRouteMap() {
                    if (typeof L === 'undefined' || !this.map || !this.routeLayer || this.stops.length === 0) return;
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
                        const ctrl = new AbortController();
                        const t = setTimeout(() => ctrl.abort(), 7000);
                        try {
                            const resp = await fetch(`https://router.project-osrm.org/route/v1/driving/${coordStr}?overview=full&geometries=geojson`, { signal: ctrl.signal });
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
                        } catch (_) {
                        } finally {
                            clearTimeout(t);
                        }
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
                    try { localStorage.setItem('gke_driver_theme', this.isDark ? 'dark' : 'light'); } catch (_) {}
                    this.$nextTick(() => safeCreateIcons());
                },
                async toggleOffline() {
                    if (this.activeDraftPhotoCount > 0 || this.signatureData) {
                        await this.persistActiveStopDraft();
                    }
                    this.isOnline = !this.isOnline;
                    if (!this.isOnline) {
                        for (const k of Object.keys(this.weatherBySchoolId)) {
                            if (this.weatherBySchoolId[k]) {
                                this.weatherBySchoolId[k] = { ...this.weatherBySchoolId[k], _offlineFallback: true };
                            }
                        }
                        this.showBanner('Offline test mode ON — draft photos, deliveries & delays stay protected in IndexedDB.', 'warn', 3500);
                        return;
                    }
                    if (this.totalPendingSyncCount > 0 && !this.isSyncing) {
                        await this.syncNow(true);
                    }
                    await this.loadActiveRoute();
                    this.drawRouteMap();
                    this.fetchWeatherForStops(false);
                },
                selectSlot(slot) { this.selectedSlot = slot; },

                formatChatTime(iso) {
                    if (!iso) return '';
                    const d = new Date(iso);
                    return Number.isNaN(d.getTime()) ? String(iso).slice(11, 16) : d.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
                },
                async sendChatHeartbeat() {
                    if (!this.isOnline || this.sessionExpired) return;
                    try {
                        const res = await fetch('/api/chat/heartbeat', { method: 'POST' });
                        if (res.status === 401 || res.status === 403) this.sessionExpired = true;
                    } catch (_) {}
                },
                async loadDriverChatBootstrap() {
                    if (!this.isOnline || this.sessionExpired) return;
                    try {
                        const res = await fetch('/api/chat/channels');
                        if (res.status === 401 || res.status === 403) {
                            this.sessionExpired = true;
                            return;
                        }
                        if (!res.ok) return;
                        const data = await res.json();
                        if (data.me) {
                            this.authUser = { ...(this.authUser || {}), ...data.me };
                        }
                        this.driverIsAllRegions = Boolean(
                            data.is_all_regions
                            || !this.authUser?.assigned_region
                            || this.authUser.assigned_region === 'All Regions'
                        );
                        const regGroups = Array.isArray(data.group_channels)
                            ? data.group_channels.filter(c => c.type === 'region_gc')
                            : [];
                        this.driverGroupChannels = regGroups.length > 0
                            ? regGroups
                            : (data.driver_region_gc ? [data.driver_region_gc] : []);
                        this.driverCoordChannel = data.driver_coordinator || null;
                        this.driverRegionGc = data.driver_region_gc || this.driverGroupChannels[0] || null;

                        // Keep current selection if still valid; otherwise prefer active stop's region or server default
                        const stillValid = this.selectedRegionGcId
                            && this.driverGroupChannels.some(c => Number(c.id) === Number(this.selectedRegionGcId));
                        if (!stillValid) {
                            const stopReg = String(this.activeSchool?.region || '').trim().toLowerCase();
                            const stopMatch = stopReg
                                ? this.driverGroupChannels.find(c => String(c.region || '').trim().toLowerCase() === stopReg)
                                : null;
                            this.selectedRegionGcId = (stopMatch?.id || this.driverRegionGc?.id || this.driverGroupChannels[0]?.id || null);
                        }

                        this.chatTotalUnread = Number(data.total_unread || 0);
                        if (this.driverCoordChannel) {
                            this.coordinator = {
                                name: this.driverCoordChannel.name,
                                phone: this.driverCoordChannel.phone || this.coordinator.phone
                            };
                        }
                    } catch (_) {}
                },
                async selectDriverRegionGc(channelId) {
                    this.selectedRegionGcId = Number(channelId);
                    this.chatMessages = [];
                    await this.loadChatMessages(true);
                    await this.loadDriverChatBootstrap();
                },
                async openChat() {
                    this.chatOpen = true;
                    await this.loadDriverChatBootstrap();
                    await this.loadChatMessages(true);
                    this.$nextTick(() => safeCreateIcons());
                },
                async switchDriverChatTab(tab) {
                    this.driverChatTab = tab;
                    this.chatMessages = [];
                    await this.loadChatMessages(true);
                    await this.loadDriverChatBootstrap();
                },
                async loadChatMessages(scrollBottom = false) {
                    const chanId = this.activeDriverChannelId;
                    if (!chanId || !this.isOnline || this.sessionExpired) return;
                    try {
                        const res = await fetch(`/api/chat/channels/${chanId}/messages`);
                        if (res.status === 401 || res.status === 403) {
                            this.sessionExpired = true;
                            return;
                        }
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
                    if (!this.isOnline) {
                        this.showBanner('Offline — chat messages require signal. Use SMS or Report Delay (queues offline).', 'warn', 4500);
                        return;
                    }
                    this.newChatText = '';
                    try {
                        const res = await fetch(`/api/chat/channels/${chanId}/messages`, {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify({ message: text })
                        });
                        if (res.status === 401 || res.status === 403) {
                            this.sessionExpired = true;
                            this.newChatText = text;
                            this.showBanner('Session expired — please sign in again to send chat messages.', 'error', 5000);
                            return;
                        }
                        if (res.ok) {
                            await this.loadChatMessages(true);
                            await this.loadDriverChatBootstrap();
                        } else {
                            this.newChatText = text;
                            this.showBanner('Unable to send message right now. Please retry.', 'warn', 4000);
                        }
                    } catch (_) {
                        this.newChatText = text;
                        this.showBanner('Connection lost — message not sent. Retry when signal returns.', 'warn', 4500);
                    }
                },

                async computeSha256Hex(bufferLike) {
                    try {
                        if (typeof crypto === 'undefined' || !crypto.subtle) return null;
                        const bytes = bufferLike instanceof Uint8Array ? bufferLike : new Uint8Array(bufferLike);
                        const digest = await crypto.subtle.digest('SHA-256', bytes);
                        return Array.from(new Uint8Array(digest)).map(b => b.toString(16).padStart(2, '0')).join('');
                    } catch (_) {
                        return null;
                    }
                },

                dataUriToUint8Array(dataUri) {
                    const idx = String(dataUri || '').indexOf(',');
                    if (idx < 0) return new Uint8Array(0);
                    const bin = atob(dataUri.slice(idx + 1));
                    const out = new Uint8Array(bin.length);
                    for (let i = 0; i < bin.length; i++) out[i] = bin.charCodeAt(i);
                    return out;
                },

                // Memory-safe camera capture: URL.createObjectURL + aspect-ratio resize (max 1024px) + adaptive JPEG (<350 KB) + real GPS watermark + SHA-256 hashes
                processCapturedPhoto(event) {
                    const file = event.target?.files?.[0];
                    if (event.target) event.target.value = ''; // Always reset so re-takes trigger @change
                    if (!file || !this.selectedSlot) return;

                    this.processingPhoto = true;
                    const targetSlot = this.selectedSlot;
                    const isDeliverySection = !targetSlot.code.startsWith('ID-');
                    const coords = this.resolveCaptureCoords();
                    const origHashPromise = file.arrayBuffer().then(buf => this.computeSha256Hex(buf)).catch(() => null);
                    const objectUrl = URL.createObjectURL(file);
                    const img = new Image();

                    img.onload = async () => {
                        try {
                            URL.revokeObjectURL(objectUrl);
                            const canvas = document.getElementById('watermarkCanvas');
                            const ctx = canvas.getContext('2d');

                            // Aspect-ratio-preserving downscale to max 1024px on longest side (zero stretching on portrait or IDs!)
                            const MAX_DIM = 1024;
                            const srcW = img.naturalWidth || img.width || 1024;
                            const srcH = img.naturalHeight || img.height || 768;
                            const scale = Math.min(1, MAX_DIM / Math.max(srcW, srcH));
                            const targetW = Math.max(1, Math.round(srcW * scale));
                            const targetH = Math.max(1, Math.round(srcH * scale));

                            canvas.width = targetW;
                            canvas.height = targetH;
                            ctx.drawImage(img, 0, 0, targetW, targetH);

                            if (isDeliverySection) {
                                this.drawWatermark(ctx, targetW, targetH, coords);
                            }

                            // Adaptive JPEG compression targeting <= 350 KB for fast mobile cellular uploads
                            let quality = 0.72;
                            let compressedUri = canvas.toDataURL('image/jpeg', quality);
                            while (Math.round((compressedUri.length * 3) / 4 / 1024) > 350 && quality > 0.45) {
                                quality = Number((quality - 0.1).toFixed(2));
                                compressedUri = canvas.toDataURL('image/jpeg', quality);
                            }

                            // Immediately release mobile GPU canvas memory
                            canvas.width = 1;
                            canvas.height = 1;

                            const [origSha, wmSha] = await Promise.all([
                                origHashPromise,
                                this.computeSha256Hex(this.dataUriToUint8Array(compressedUri))
                            ]);

                            targetSlot.photoData = compressedUri;
                            targetSlot.capture_lat = coords.lat;
                            targetSlot.capture_lng = coords.lng;
                            targetSlot.altitude_msnm = coords.altitude;
                            targetSlot.gps_source = coords.source;
                            targetSlot.captured_at = new Date().toISOString();
                            targetSlot.original_sha256 = origSha;
                            targetSlot.watermarked_sha256 = wmSha;

                            await this.saveCurrentSlotToStopMap(targetSlot);
                            const approxKb = Math.round((compressedUri.length * 3) / 4 / 1024);
                            this.showBanner(`${targetSlot.code} captured (${targetW}×${targetH}, ~${approxKb} KB, ${coords.tag}).`, 'ok', 2800);
                        } catch (err) {
                            this.showBanner('Photo capture failed: ' + (err?.message || 'Memory error'), 'error', 5000);
                        } finally {
                            this.processingPhoto = false;
                        }
                    };

                    img.onerror = () => {
                        URL.revokeObjectURL(objectUrl);
                        this.processingPhoto = false;
                        this.showBanner('Could not decode selected image. Please try again.', 'error', 4000);
                    };

                    img.src = objectUrl;
                },

                async fetchWithTimeout(url, options = {}, timeoutMs = 45000) {
                    const effectiveTimeout = Math.max(45000, Number(timeoutMs || 45000));
                    if (typeof AbortController === 'undefined') {
                        return fetch(url, options);
                    }
                    const ctrl = new AbortController();
                    const timer = setTimeout(() => ctrl.abort(), effectiveTimeout);
                    try {
                        return await fetch(url, { ...options, signal: ctrl.signal });
                    } finally {
                        clearTimeout(timer);
                    }
                },

                async enqueueOfflineDelivery(payload, reasonMsg = '') {
                    const missingCodes = this.getMissingRequiredPhotoCodes(payload?.delivery_photos, payload?.id_photos);
                    if (missingCodes.length > 0) {
                        this.showBanner(
                            `Cannot queue incomplete POD — missing ${missingCodes.length} required photo(s): ${missingCodes.join(', ')}.`,
                            'error',
                            6000
                        );
                        return false;
                    }
                    try {
                        await GkeDriverStore.addQueueItem(payload);
                        this.offlineQueue = await GkeDriverStore.getQueue();
                        this.showBanner(
                            reasonMsg || `Stop ${this.activeStopIndex + 1} saved to IndexedDB Offline Queue (${this.offlineQueue.length} pending).`,
                            'warn',
                            5000
                        );
                        return true;
                    } catch (err) {
                        this.showBanner('Offline storage error: ' + (err?.message || 'Unable to queue delivery'), 'error', 6000);
                        return false;
                    }
                },

                async clearStopDraft(draftKey) {
                    if (!draftKey) return;
                    const keyStr = String(draftKey);
                    if (this.draftPodsByKey && this.draftPodsByKey[keyStr]) {
                        const next = { ...this.draftPodsByKey };
                        delete next[keyStr];
                        this.draftPodsByKey = next;
                    }
                    await GkeDriverStore.deleteDraftPod(keyStr);
                    // Clean up legacy map entry if one existed
                    if (this.stopPhotosMap && this.stopPhotosMap[keyStr]) {
                        delete this.stopPhotosMap[keyStr];
                        await GkeDriverStore.putCache(this.draftPhotosCacheKey, this.stopPhotosMap);
                    }
                },

                async clearStopDraftPhotos(stopKey) {
                    await this.clearStopDraft(stopKey);
                },

                advanceAfterStopCompleted() {
                    const nextPendingIdx = this.stops.findIndex(s => this.normalizeStatus(s.stop_status || s.delivery_status) !== 'Done');
                    if (nextPendingIdx >= 0) {
                        this.viewingCompletedStop = false;
                        this.setActiveStop(this.stops[nextPendingIdx], nextPendingIdx);
                    } else {
                        // All stops are done — show clear All Completed summary card instead of an empty or stale screen
                        this.viewingCompletedStop = false;
                    }
                },

                async completeDelivery() {
                    // Enforce mandatory 7-photo DepEd POD verification checklist (DEL-1..DEL-4 + ID-1..ID-3 with valid non-empty image data)
                    const missingCodes = this.getMissingRequiredPhotoCodes(this.deliverySlots, this.idSlots);
                    if (missingCodes.length > 0) {
                        const firstCode = missingCodes[0];
                        const isDelMissing = firstCode.startsWith('DEL-');
                        this.currentSection = isDelMissing ? 'A' : 'B';
                        const targetSlot = (isDelMissing ? this.deliverySlots : this.idSlots).find(s => s.code === firstCode);
                        if (targetSlot) this.selectSlot(targetSlot);
                        this.showBanner(
                            `Mandatory 7-Photo DepEd Checklist incomplete — missing ${missingCodes.length} photo(s): ${missingCodes.join(', ')}. Capture all 4 delivery + 3 signatory ID photos first.`,
                            'error',
                            6000
                        );
                        return;
                    }

                    const activeIdx = this.activeStopIndex;
                    const activeStopObj = this.stops[activeIdx] || this.activeSchool;
                    const draftKey = this.makeDraftKey(activeStopObj);
                    const completedSchoolName = this.activeSchool.name || activeStopObj?.school_name || 'Assigned School';
                    const fallbackCoords = this.resolveCaptureCoords();
                    const deliveredAtIso = new Date().toISOString();

                    // Ensure latest receiver details & signature are saved into `draft_pods` BEFORE attempting upload
                    await this.persistActiveStopDraft();

                    const recipientName = String(this.receiverDraft?.name || this.activeSchool.contact_person || '').trim();
                    const recipientDesignation = String(this.receiverDraft?.position || this.activeSchool.contact_position || '').trim();
                    const recipientContact = String(this.receiverDraft?.contact || this.activeSchool.contact_number || '').trim();
                    const sigData = this.signatureData || null;

                    const payload = {
                        draftKey,
                        project_id: Number(this.activeSchool.projectId || activeStopObj?.project_id || 1),
                        school_id: String(this.activeSchool.school_id || activeStopObj?.school_id || '').trim(),
                        school_db_id: Number(activeStopObj?.school_db_id || this.activeSchool.id || 0) || null,
                        school_name: completedSchoolName,
                        date_received: new Date().toISOString().slice(0, 10),
                        delivered_at: deliveredAtIso,
                        recipient_name: recipientName,
                        recipient_designation: recipientDesignation,
                        recipient_contact: recipientContact,
                        signature_data: sigData,
                        receiver_name: recipientName,
                        receiver_designation: recipientDesignation,
                        receiver_mobile: recipientContact,
                        receiver_signature: sigData,
                        total_cartons: this.activeSchool.cartons,
                        delivery_photos: this.deliverySlots.filter(s => this.isValidPhotoDataUri(s.photoData)).map(s => ({
                            code: s.code,
                            label: s.label,
                            dataUrl: s.photoData,
                            capture_lat: s.capture_lat ?? fallbackCoords.lat,
                            capture_lng: s.capture_lng ?? fallbackCoords.lng,
                            altitude_msnm: s.altitude_msnm ?? fallbackCoords.altitude,
                            gps_source: s.gps_source || fallbackCoords.source,
                            captured_at: s.captured_at || new Date().toISOString(),
                            original_sha256: s.original_sha256 || null,
                            watermarked_sha256: s.watermarked_sha256 || null
                        })),
                        id_photos: this.idSlots.filter(s => this.isValidPhotoDataUri(s.photoData)).map(s => ({
                            code: s.code,
                            label: s.label,
                            dataUrl: s.photoData,
                            capture_lat: s.capture_lat ?? fallbackCoords.lat,
                            capture_lng: s.capture_lng ?? fallbackCoords.lng,
                            altitude_msnm: s.altitude_msnm ?? fallbackCoords.altitude,
                            gps_source: s.gps_source || fallbackCoords.source,
                            captured_at: s.captured_at || new Date().toISOString(),
                            original_sha256: s.original_sha256 || null,
                            watermarked_sha256: s.watermarked_sha256 || null
                        }))
                    };
                    const totalPhotosCount = payload.delivery_photos.length + payload.id_photos.length;
                    const hasSignature = Boolean(sigData);

                    const prevStopState = this.stops[activeIdx] ? {
                        stop_status: this.stops[activeIdx].stop_status,
                        delivery_status: this.stops[activeIdx].delivery_status,
                        delivered_at: this.stops[activeIdx].delivered_at,
                        date_received: this.stops[activeIdx].date_received,
                        received_by: this.stops[activeIdx].received_by,
                        delivery_recipient_name: this.stops[activeIdx].delivery_recipient_name,
                        photos_count: this.stops[activeIdx].photos_count,
                        has_signature: this.stops[activeIdx].has_signature
                    } : null;

                    const revertOptimisticStop = async () => {
                        if (this.stops[activeIdx] && prevStopState) {
                            Object.assign(this.stops[activeIdx], prevStopState);
                            this.drawRouteMap();
                            await this.persistOfflineRouteCache();
                        }
                    };

                    // If offline, session expired, or a background sync mutex is already active:
                    // Queue safely in IndexedDB AND keep `draft_pods` intact until server confirms 200 OK!
                    if (!this.isOnline || this.sessionExpired || this.isSyncing) {
                        const queued = await this.enqueueOfflineDelivery(
                            payload,
                            this.sessionExpired
                                ? 'Session expired — delivery & draft safely saved in IndexedDB. Sign in to sync.'
                                : (this.isSyncing ? 'Sync already in progress — stop queued in IndexedDB for immediate upload.' : '')
                        );
                        if (!queued) return;
                        if (this.stops[activeIdx]) {
                            this.stops[activeIdx].stop_status = 'Done';
                            this.stops[activeIdx].delivery_status = 'Done';
                            this.stops[activeIdx].delivered_at = deliveredAtIso;
                            this.stops[activeIdx].date_received = payload.date_received;
                            if (recipientName) {
                                this.stops[activeIdx].received_by = recipientName;
                                this.stops[activeIdx].delivery_recipient_name = recipientName;
                            }
                            this.stops[activeIdx].photos_count = Math.max(Number(this.stops[activeIdx].photos_count || 0), totalPhotosCount);
                            this.stops[activeIdx].has_signature = Boolean(this.stops[activeIdx].has_signature || hasSignature);
                            this.drawRouteMap();
                            await this.persistOfflineRouteCache();
                        }
                        if (this.isSyncing && this.isOnline && !this.sessionExpired) this.syncPendingFollowUp = true;
                        this.advanceAfterStopCompleted();
                        return;
                    }

                    if (this.stops[activeIdx]) {
                        this.stops[activeIdx].stop_status = 'Done';
                        this.stops[activeIdx].delivery_status = 'Done';
                        this.stops[activeIdx].delivered_at = deliveredAtIso;
                        this.stops[activeIdx].date_received = payload.date_received;
                        if (recipientName) {
                            this.stops[activeIdx].received_by = recipientName;
                            this.stops[activeIdx].delivery_recipient_name = recipientName;
                        }
                        this.stops[activeIdx].photos_count = Math.max(Number(this.stops[activeIdx].photos_count || 0), totalPhotosCount);
                        this.stops[activeIdx].has_signature = Boolean(this.stops[activeIdx].has_signature || hasSignature);
                        this.drawRouteMap();
                        await this.persistOfflineRouteCache();
                    }

                    this.isSyncing = true;
                    this.syncing = true;
                    try {
                        const res = await this.fetchWithTimeout('/api/v1/driver/sync', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify(payload)
                        }, 45000);
                        if (res.status === 401 || res.status === 403) {
                            this.sessionExpired = true;
                            // Keep draft_pods intact until server confirms 200 OK
                            await this.enqueueOfflineDelivery(
                                payload,
                                'Session expired (401/403) — delivery & photos safely saved in IndexedDB. Sign in to finish sync.'
                            );
                        } else if (res.status === 400 || res.status === 404 || res.status === 413) {
                            // Validation, missing school, or payload size rejection: do NOT enqueue invalid payload, revert optimistic Done state
                            let errData = null;
                            try { errData = await res.json(); } catch (_) {}
                            await revertOptimisticStop();
                            this.showBanner(
                                errData?.error || 'POD upload rejected — verify the assigned school and ensure all 7 required photos (DEL-1..4 & ID-1..3) are valid and under 5 MB.',
                                'error',
                                7000
                            );
                        } else if (res.ok) {
                            this.sessionExpired = false;
                            let respData = null;
                            try { respData = await res.json(); } catch (_) {}
                            // ONLY delete draft_pods AFTER server confirms 200 OK!
                            await this.clearStopDraft(draftKey);
                            const confirmedCount = Number(respData?.photos_saved?.total ?? totalPhotosCount);
                            const confirmedSig = Boolean(respData?.signature_saved ?? hasSignature);
                            if (this.stops[activeIdx]) {
                                this.stops[activeIdx].delivered_at = respData?.delivered_at || deliveredAtIso;
                                this.stops[activeIdx].photos_count = Math.max(Number(this.stops[activeIdx].photos_count || 0), confirmedCount);
                                this.stops[activeIdx].has_signature = Boolean(this.stops[activeIdx].has_signature || confirmedSig);
                                await this.persistOfflineRouteCache();
                            }
                            this.setSyncConfirmation(respData?.school_name || completedSchoolName, confirmedCount, confirmedSig, 0);
                            this.showBanner(
                                `✓ Delivery Synced to HQ — ${respData?.school_name || completedSchoolName} (${confirmedCount}/7 Photos${confirmedSig ? ' + Signature' : ''} Verified)`,
                                'ok',
                                6000
                            );
                            this.advanceAfterStopCompleted();
                        } else {
                            // Transient 5xx server error: keep draft_pods intact and queue for auto-sync
                            await this.enqueueOfflineDelivery(payload, 'Server busy — saved to IndexedDB Offline Queue for auto-sync.');
                        }
                    } catch (_) {
                        // Connection dropped: keep draft_pods intact and queue for auto-sync
                        await this.enqueueOfflineDelivery(payload, 'Connection dropped — saved to IndexedDB Offline Queue for auto-sync.');
                    } finally {
                        this.isSyncing = false;
                        this.syncing = false;
                        if (this.syncPendingFollowUp && this.isOnline && !this.sessionExpired && this.totalPendingSyncCount > 0) {
                            this.syncPendingFollowUp = false;
                            this.syncNow(true);
                        }
                    }
                },

                openDelaySheet() {
                    const coords = this.resolveCaptureCoords();
                    this.delayForm = {
                        category: 'Typhoon / Heavy Rain',
                        notes: '',
                        latitude: coords.lat,
                        longitude: coords.lng,
                        gpsTag: coords.tag
                    };
                    this.delaySheetOpen = true;
                },

                async enqueuePendingDelay(payload, customMsg = '') {
                    try {
                        await GkeDriverStore.addPendingDelay(payload);
                        this.pendingDelays = await GkeDriverStore.getPendingDelays();
                        this.showBanner(
                            customMsg || `Delay report queued offline in IndexedDB (${this.pendingDelays.length} pending). Auto-sends on reconnect.`,
                            'warn',
                            5000
                        );
                        return true;
                    } catch (err) {
                        this.showBanner('Unable to queue delay offline: ' + (err?.message || 'Storage error'), 'error', 5000);
                        return false;
                    }
                },

                async submitDelayReport() {
                    if (!this.delayForm.category || this.submittingDelay) return;
                    const coords = this.resolveCaptureCoords();
                    const payload = {
                        school_id: this.activeSchool.school_id || '',
                        school_db_id: this.activeSchool.id || null,
                        category: this.delayForm.category,
                        notes: String(this.delayForm.notes || '').trim(),
                        latitude: this.delayForm.latitude ?? coords.lat,
                        longitude: this.delayForm.longitude ?? coords.lng,
                        reported_at: new Date().toISOString()
                    };

                    // Immediately reflect delay locally on active stop card
                    if (this.stops[this.activeStopIndex]) {
                        const st = this.stops[this.activeStopIndex];
                        if (this.normalizeStatus(st.stop_status || st.delivery_status) !== 'Done') {
                            st.stop_status = 'Delayed';
                        }
                        st.latest_delay = {
                            category: payload.category,
                            notes: payload.notes,
                            reported_at: payload.reported_at
                        };
                        this.drawRouteMap();
                        await this.persistOfflineRouteCache();
                    }

                    this.delaySheetOpen = false;

                    if (!this.isOnline || this.sessionExpired) {
                        await this.enqueuePendingDelay(
                            payload,
                            this.sessionExpired
                                ? 'Session expired — delay report safely queued in IndexedDB pendingDelays. Sign in to sync.'
                                : ''
                        );
                        return;
                    }

                    this.submittingDelay = true;
                    try {
                        const res = await this.fetchWithTimeout('/api/v1/driver/delay-report', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify(payload)
                        }, 45000);
                        if (res.status === 401 || res.status === 403) {
                            this.sessionExpired = true;
                            await this.enqueuePendingDelay(payload, 'Session expired (401/403) — delay safely preserved in IndexedDB pendingDelays. Sign in to sync.');
                        } else if (res.ok) {
                            this.sessionExpired = false;
                            const data = await res.json();
                            const chNote = data.chat_channel_name ? ` Alert posted to ${data.chat_channel_name}.` : '';
                            this.showBanner(`Delay reported (${payload.category}).${chNote}`, 'warn', 5500);
                        } else {
                            await this.enqueuePendingDelay(payload, 'Server busy — delay report saved to IndexedDB pendingDelays queue.');
                        }
                    } catch (_) {
                        await this.enqueuePendingDelay(payload, 'Connection dropped — delay report saved to IndexedDB pendingDelays queue.');
                    } finally {
                        this.submittingDelay = false;
                    }
                },

                async syncNow(isAuto = false) {
                    if (!this.isOnline) {
                        if (!isAuto) this.showBanner('Device is OFFLINE. Will auto-sync when connection returns.', 'warn', 4000);
                        return;
                    }
                    // Strict isSyncing mutex lock prevents duplicate uploads when signal flickers
                    if (this.isSyncing) {
                        this.syncPendingFollowUp = true;
                        return;
                    }

                    this.isSyncing = true;
                    this.syncing = true;
                    let syncedDeliveries = 0;
                    let syncedDelays = 0;
                    let authBlocked = false;
                    let lastSyncedSummary = null;

                    try {
                        const items = await GkeDriverStore.getQueue();
                        for (const item of items) {
                            if (!this.isOnline) break;
                            try {
                                const res = await this.fetchWithTimeout('/api/v1/driver/sync', {
                                    method: 'POST',
                                    headers: { 'Content-Type': 'application/json' },
                                    body: JSON.stringify(item)
                                }, 45000);
                                if (res.status === 401 || res.status === 403) {
                                    // NEVER delete unsynced IndexedDB items or drafts on auth failure!
                                    this.sessionExpired = true;
                                    authBlocked = true;
                                    break;
                                }
                                if (res.status === 400 || res.status === 404 || res.status === 413) {
                                    // Permanently invalid/stale queued payload: drop from queue so it never stays stuck in IndexedDB
                                    let errData = null;
                                    try { errData = await res.json(); } catch (_) {}
                                    await GkeDriverStore.deleteQueueItem(item.queueId);
                                    this.showBanner(
                                        errData?.error || `Queued POD for ${item.school_name || item.school_id} could not be synced (HTTP ${res.status}) and was cleared from queue.`,
                                        'error',
                                        7500
                                    );
                                    continue;
                                }
                                if (res.ok) {
                                    this.sessionExpired = false;
                                    let respData = null;
                                    try { respData = await res.json(); } catch (_) {}
                                    await GkeDriverStore.deleteQueueItem(item.queueId);
                                    // ONLY delete stop's draft_pods entry AFTER server confirms 200 OK!
                                    const dk = item.draftKey || this.makeDraftKey(item);
                                    await this.clearStopDraft(dk);
                                    syncedDeliveries++;

                                    const itemPhotosCount = Number(
                                        respData?.photos_saved?.total
                                        ?? ((item.delivery_photos?.length || 0) + (item.id_photos?.length || 0))
                                    );
                                    const itemHasSig = Boolean(respData?.signature_saved ?? item.signature_data);
                                    const matchedStop = this.stops.find(s =>
                                        this.makeDraftKey(s) === dk
                                        || (item.school_db_id && Number(s.school_db_id || s.id) === Number(item.school_db_id))
                                        || String(s.school_id || '') === String(item.school_id || '')
                                    );
                                    const resolvedName = respData?.school_name || item.school_name || matchedStop?.school_name || `School ${item.school_id || ''}`.trim();
                                    if (matchedStop) {
                                        matchedStop.stop_status = 'Done';
                                        matchedStop.delivery_status = 'Done';
                                        matchedStop.delivered_at = respData?.delivered_at || item.delivered_at || item.date_received || matchedStop.delivered_at || '';
                                        if (respData?.receiver?.name || item.recipient_name) {
                                            matchedStop.received_by = respData?.receiver?.name || item.recipient_name;
                                            matchedStop.delivery_recipient_name = respData?.receiver?.name || item.recipient_name;
                                        }
                                        matchedStop.photos_count = Math.max(Number(matchedStop.photos_count || 0), itemPhotosCount);
                                        matchedStop.has_signature = Boolean(matchedStop.has_signature || itemHasSig);
                                    }
                                    lastSyncedSummary = {
                                        schoolName: resolvedName,
                                        photoCount: itemPhotosCount,
                                        hasSignature: itemHasSig
                                    };
                                }
                            } catch (_) {
                                // Network drop mid-sync: stop loop cleanly and keep remaining items & drafts intact
                                break;
                            }
                        }

                        if (!authBlocked && this.isOnline) {
                            const delayItems = await GkeDriverStore.getPendingDelays();
                            for (const dItem of delayItems) {
                                if (!this.isOnline) break;
                                try {
                                    const res = await this.fetchWithTimeout('/api/v1/driver/delay-report', {
                                        method: 'POST',
                                        headers: { 'Content-Type': 'application/json' },
                                        body: JSON.stringify(dItem)
                                    }, 45000);
                                    if (res.status === 401 || res.status === 403) {
                                        // NEVER delete unsynced delay reports on auth failure!
                                        this.sessionExpired = true;
                                        authBlocked = true;
                                        break;
                                    }
                                    if (res.ok) {
                                        this.sessionExpired = false;
                                        await GkeDriverStore.deletePendingDelay(dItem.delayQueueId);
                                        syncedDelays++;
                                    }
                                } catch (_) {
                                    break;
                                }
                            }
                        }

                        this.offlineQueue = await GkeDriverStore.getQueue();
                        this.pendingDelays = await GkeDriverStore.getPendingDelays();
                        if (syncedDeliveries > 0) {
                            await this.persistOfflineRouteCache();
                            this.drawRouteMap();
                        }
                    } finally {
                        this.isSyncing = false;
                        this.syncing = false;
                    }

                    if (authBlocked) {
                        this.showBanner(
                            `Session expired (401/403). Your ${this.totalPendingSyncCount} unsynced item(s) remain safely saved in IndexedDB — please sign in again to finish syncing.`,
                            'error',
                            8000
                        );
                        return;
                    }

                    if (lastSyncedSummary && syncedDeliveries > 0) {
                        this.setSyncConfirmation(
                            lastSyncedSummary.schoolName,
                            lastSyncedSummary.photoCount,
                            lastSyncedSummary.hasSignature,
                            Math.max(0, syncedDeliveries - 1)
                        );
                        if (this.remainingStopsCount === 0) {
                            this.viewingCompletedStop = false;
                        }
                    }

                    const totalSynced = syncedDeliveries + syncedDelays;
                    if (this.totalPendingSyncCount === 0 && totalSynced > 0) {
                        const parts = [];
                        if (syncedDeliveries > 0) parts.push(`${syncedDeliveries} delivery(s)`);
                        if (syncedDelays > 0) parts.push(`${syncedDelays} delay report(s)`);
                        this.showBanner(`Auto-synced ${parts.join(' & ')} to GKE Server!`, 'ok', 4500);
                    } else if (!isAuto) {
                        this.showBanner(
                            this.totalPendingSyncCount === 0 ? 'All queued deliveries & delay reports are synced!' : `${this.totalPendingSyncCount} item(s) still waiting to sync.`,
                            this.totalPendingSyncCount === 0 ? 'ok' : 'warn',
                            4500
                        );
                    }

                    if (this.syncPendingFollowUp && this.isOnline && !this.sessionExpired && this.totalPendingSyncCount > 0) {
                        this.syncPendingFollowUp = false;
                        await this.syncNow(true);
                    }
                },

                async checkSyncStatus() {
                    if (this.checkingSync) return;
                    this.checkingSync = true;
                    try {
                        this.offlineQueue = await GkeDriverStore.getQueue();
                        this.pendingDelays = await GkeDriverStore.getPendingDelays();
                        await this.hydrateDraftPodsFromStore();

                        if (!this.isOnline) {
                            const pending = this.totalPendingSyncCount;
                            const msg = `Saved Offline — ${pending} item${pending === 1 ? '' : 's'} safely queued on device and ready to auto-sync`;
                            this.lastSyncCheckMessage = msg;
                            this.lastSyncCheckType = 'warn';
                            this.showBanner(msg, 'warn', 5500);
                            return;
                        }

                        // 1. Flush any pending IndexedDB items first
                        if (this.totalPendingSyncCount > 0 && !this.isSyncing) {
                            await this.syncNow(true);
                        }

                        // 2. Verify live server sync state via GET /api/v1/driver/sync-status (fallback to /api/v1/routes/active)
                        const drvParam = this.authUser?.role === 'Field Driver' ? `?driver_id=${this.authUser.id}` : '';
                        let syncedStopsCount = this.completedStopsCount;
                        let verifiedWithServer = false;

                        let res = await this.fetchWithTimeout('/api/v1/driver/sync-status' + drvParam, {}, 45000);
                        if (res.status === 404) {
                            res = await this.fetchWithTimeout('/api/v1/routes/active' + drvParam, {}, 45000);
                        }
                        if (res.status === 401 || res.status === 403) {
                            this.sessionExpired = true;
                            const msg = `Session expired (401/403) — ${this.totalPendingSyncCount} item${this.totalPendingSyncCount === 1 ? '' : 's'} safely kept in offline storage.`;
                            this.lastSyncCheckMessage = msg;
                            this.lastSyncCheckType = 'error';
                            this.showBanner(msg, 'error', 6500);
                            return;
                        }
                        if (res.ok) {
                            this.sessionExpired = false;
                            const data = await res.json();
                            if (typeof data.synced_stops === 'number') {
                                syncedStopsCount = data.synced_stops;
                            } else if (Array.isArray(data.stops)) {
                                syncedStopsCount = data.stops.filter(s => this.normalizeStatus(s.stop_status || s.delivery_status) === 'Done').length;
                            }
                            verifiedWithServer = true;
                            await this.loadActiveRoute();
                            this.drawRouteMap();
                        }

                        this.offlineQueue = await GkeDriverStore.getQueue();
                        this.pendingDelays = await GkeDriverStore.getPendingDelays();
                        const pendingNow = this.totalPendingSyncCount;

                        if (verifiedWithServer && pendingNow === 0) {
                            const msg = `✓ All Caught Up — ${syncedStopsCount} stop${syncedStopsCount === 1 ? '' : 's'} synced on server, 0 pending locally`;
                            this.lastSyncCheckMessage = msg;
                            this.lastSyncCheckType = 'ok';
                            this.showBanner(msg, 'ok', 5500);
                        } else if (verifiedWithServer) {
                            const msg = `Server Verified — ${syncedStopsCount} stop${syncedStopsCount === 1 ? '' : 's'} synced on server, ${pendingNow} pending locally`;
                            this.lastSyncCheckMessage = msg;
                            this.lastSyncCheckType = 'warn';
                            this.showBanner(msg, 'warn', 5500);
                        } else {
                            const msg = `Saved Offline — ${pendingNow} item${pendingNow === 1 ? '' : 's'} safely queued on device and ready to auto-sync`;
                            this.lastSyncCheckMessage = msg;
                            this.lastSyncCheckType = 'warn';
                            this.showBanner(msg, 'warn', 5500);
                        }
                    } catch (_) {
                        const pendingNow = this.totalPendingSyncCount;
                        const msg = `Saved Offline — ${pendingNow} item${pendingNow === 1 ? '' : 's'} safely queued on device and ready to auto-sync`;
                        this.lastSyncCheckMessage = msg;
                        this.lastSyncCheckType = 'warn';
                        this.showBanner(msg, 'warn', 5500);
                    } finally {
                        this.checkingSync = false;
                    }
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
                    if (this.gpsWatchId !== null && 'geolocation' in navigator) {
                        try { navigator.geolocation.clearWatch(this.gpsWatchId); } catch (_) {}
                    }
                    if (this.isOnline) {
                        const ctrl = new AbortController();
                        const t = setTimeout(() => ctrl.abort(), 3000);
                        try {
                            await fetch('/api/v1/auth/logout', { method: 'POST', signal: ctrl.signal });
                        } catch (_) {
                        } finally {
                            clearTimeout(t);
                        }
                    }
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

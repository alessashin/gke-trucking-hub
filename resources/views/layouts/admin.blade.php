<!DOCTYPE html>
<html lang="en" class="h-full bg-slate-50">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'Dashboard') | GKE Logistics Hub</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        royal: {
                            50: '#eff6ff',
                            100: '#dbeafe',
                            200: '#bfdbfe',
                            300: '#93c5fd',
                            400: '#60a5fa',
                            500: '#3b82f6',
                            600: '#2563eb',
                            700: '#1d4ed8',
                            800: '#1e40af',
                            900: '#1e3a8a',
                            950: '#0f2352',
                            sidebar: '#0e265c',
                            navactive: '#1e40af'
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
        .custom-scrollbar::-webkit-scrollbar { width: 6px; }
        .custom-scrollbar::-webkit-scrollbar-track { background: transparent; }
        .custom-scrollbar::-webkit-scrollbar-thumb { background: rgba(255,255,255,0.2); border-radius: 3px; }
    </style>
    <script>
        window.__GKE_USER__ = {{ $authUserJson ?? 'null' }};
    </script>
</head>
<body class="h-full font-sans antialiased text-slate-800" x-data="adminShell()" x-init="initShell()">

    <div class="flex h-screen overflow-hidden">
        <!-- 1. LEFT SIDEBAR (Royal-blue aesthetic) -->
        <aside class="flex flex-col flex-shrink-0 w-64 text-white transition-all duration-300 bg-royal-sidebar shadow-xl">
            <!-- Brand Logo -->
            <div class="flex items-center gap-3 px-5 py-5 border-b border-blue-900/60 bg-royal-950/40">
                <div class="flex items-center justify-center w-10 h-10 font-black tracking-wider text-white rounded-lg shadow-inner bg-gradient-to-br from-blue-500 to-indigo-700">
                    <i data-lucide="truck" class="w-6 h-6"></i>
                </div>
                <div>
                    <h1 class="text-base font-bold tracking-tight text-white leading-tight">GKE Trucking</h1>
                    <p class="text-xs font-medium text-blue-200/80">Logistics Hub &bull; DepEd</p>
                </div>
            </div>

            <!-- Navigation Links -->
            <div class="flex-1 px-3 py-4 space-y-1 overflow-y-auto custom-scrollbar">
                <div class="px-3 pb-2 text-[10px] font-semibold tracking-wider text-blue-300/70 uppercase">Main Menu</div>

                <a href="/dashboard" class="flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-medium transition-colors hover:bg-blue-800/60 hover:text-white"
                   :class="currentPath === '/dashboard' || currentPath === '/' ? 'bg-royal-600 text-white shadow-sm font-semibold' : 'text-blue-100/90'">
                    <i data-lucide="layout-dashboard" class="w-4 h-4"></i>
                    <span>Dashboard</span>
                </a>

                <a href="/tracking" class="flex items-center justify-between px-3 py-2.5 rounded-lg text-sm font-medium transition-colors hover:bg-blue-800/60 hover:text-white"
                   :class="currentPath.includes('/tracking') ? 'bg-royal-600 text-white shadow-sm font-semibold' : 'text-blue-100/90'">
                    <div class="flex items-center gap-3">
                        <i data-lucide="map-pin" class="w-4 h-4"></i>
                        <span>Live Tracking</span>
                    </div>
                    <span class="px-1.5 py-0.5 text-[10px] font-bold tracking-wider text-blue-200 uppercase bg-blue-500/30 rounded border border-blue-400/40 animate-pulse">Live</span>
                </a>

                <a href="/shipments" class="flex items-center justify-between px-3 py-2.5 rounded-lg text-sm font-medium transition-colors hover:bg-blue-800/60 hover:text-white"
                   :class="currentPath.includes('/shipments') ? 'bg-royal-600 text-white shadow-sm font-semibold' : 'text-blue-100/90'">
                    <div class="flex items-center gap-3">
                        <i data-lucide="package-search" class="w-4 h-4"></i>
                        <span>Shipments</span>
                    </div>
                </a>

                <div class="pt-4 px-3 pb-2 text-[10px] font-semibold tracking-wider text-blue-300/70 uppercase">DepEd Operations</div>

                <a href="/routes" class="flex items-center justify-between px-3 py-2.5 rounded-lg text-sm font-medium transition-colors hover:bg-blue-800/60 hover:text-white"
                   :class="currentPath.includes('/routes') ? 'bg-royal-600 text-white shadow-sm font-semibold' : 'text-blue-100/90'">
                    <div class="flex items-center gap-3">
                        <i data-lucide="route" class="w-4 h-4 text-emerald-400"></i>
                        <span>Route Planner (OSRM)</span>
                    </div>
                    <span class="px-1.5 py-0.5 text-[9px] font-bold text-emerald-200 bg-emerald-500/30 rounded border border-emerald-400/30">Roads</span>
                </a>

                <a href="/schools" class="flex items-center justify-between px-3 py-2.5 rounded-lg text-sm font-medium transition-colors hover:bg-blue-800/60 hover:text-white"
                   :class="currentPath.includes('/schools') ? 'bg-royal-600 text-white shadow-sm font-semibold' : 'text-blue-100/90'">
                    <div class="flex items-center gap-3">
                        <i data-lucide="school" class="w-4 h-4"></i>
                        <span>School Directory</span>
                    </div>
                    <span class="px-1.5 py-0.5 text-[9px] font-bold text-blue-100 bg-blue-500/30 rounded">9,734</span>
                </a>

                <a href="/pod-audit" class="flex items-center justify-between px-3 py-2.5 rounded-lg text-sm font-medium transition-colors hover:bg-blue-800/60 hover:text-white"
                   :class="currentPath.includes('/pod-audit') ? 'bg-royal-600 text-white shadow-sm font-semibold' : 'text-blue-100/90'">
                    <div class="flex items-center gap-3">
                        <i data-lucide="camera" class="w-4 h-4"></i>
                        <span>POD Photo Audit</span>
                    </div>
                    <span class="px-2 py-0.5 text-[10px] font-bold text-amber-900 bg-amber-400 rounded-full">Review</span>
                </a>

                <a href="/iar-custody" class="flex items-center justify-between px-3 py-2.5 rounded-lg text-sm font-medium transition-colors hover:bg-blue-800/60 hover:text-white"
                   :class="currentPath.includes('/iar-custody') ? 'bg-royal-600 text-white shadow-sm font-semibold' : 'text-blue-100/90'">
                    <div class="flex items-center gap-3">
                        <i data-lucide="file-check-2" class="w-4 h-4"></i>
                        <span>IAR Chain-of-Custody</span>
                    </div>
                    <span class="w-2 h-2 rounded-full bg-emerald-400"></span>
                </a>

                <a href="/reports/pdf-collage" class="flex items-center justify-between px-3 py-2.5 rounded-lg text-sm font-medium transition-colors hover:bg-blue-800/60 hover:text-white"
                   :class="currentPath.startsWith('/reports/pdf-collage') ? 'bg-royal-600 text-white shadow-sm font-semibold' : 'text-blue-100/90'">
                    <div class="flex items-center gap-3">
                        <i data-lucide="file-text" class="w-4 h-4"></i>
                        <span>PDF Collage Reports</span>
                    </div>
                    <span class="px-1.5 py-0.5 text-[9px] font-bold text-blue-100 bg-blue-500/30 rounded">2-Pg</span>
                </a>

                <div class="pt-4 px-3 pb-2 text-[10px] font-semibold tracking-wider text-blue-300/70 uppercase">Fleet &amp; Administration</div>

                <a href="/vehicles" class="flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-medium transition-colors hover:bg-blue-800/60 hover:text-white"
                   :class="currentPath === '/fleet' || currentPath === '/vehicles' ? 'bg-royal-600 text-white shadow-sm font-semibold' : 'text-blue-100/90'">
                    <i data-lucide="truck" class="w-4 h-4"></i>
                    <span>Vehicles</span>
                </a>

                <a href="/maintenance" class="flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-medium transition-colors hover:bg-blue-800/60 hover:text-white"
                   :class="currentPath.startsWith('/maintenance') ? 'bg-royal-600 text-white shadow-sm font-semibold' : 'text-blue-100/90'">
                    <i data-lucide="wrench" class="w-4 h-4 text-amber-300"></i>
                    <span>Maintenance</span>
                </a>

                <a href="/drivers" class="flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-medium transition-colors hover:bg-blue-800/60 hover:text-white"
                   :class="currentPath.startsWith('/drivers') ? 'bg-royal-600 text-white shadow-sm font-semibold' : 'text-blue-100/90'">
                    <i data-lucide="users" class="w-4 h-4"></i>
                    <span>Drivers</span>
                </a>

                <a x-show="!authUser || authUser.role === 'Super Admin'" href="/admin/users" class="flex items-center justify-between px-3 py-2.5 rounded-lg text-sm font-medium transition-colors hover:bg-blue-800/60 hover:text-white"
                   :class="currentPath.includes('/admin/users') ? 'bg-royal-600 text-white shadow-sm font-semibold' : 'text-blue-100/90'">
                    <div class="flex items-center gap-3">
                        <i data-lucide="database" class="w-4 h-4 text-sky-300"></i>
                        <span>Users &amp; Database</span>
                    </div>
                    <span class="px-1.5 py-0.5 text-[9px] font-bold text-sky-200 bg-sky-500/30 rounded">Admin</span>
                </a>

                <div class="pt-4 px-3 pb-2 text-[10px] font-semibold tracking-wider text-blue-300/70 uppercase">Mobile Field App</div>

                <a href="/driver/pwa" target="_blank" class="flex items-center justify-between px-3 py-2.5 rounded-lg text-sm font-medium transition-all bg-emerald-600/30 border border-emerald-500/40 text-emerald-200 hover:bg-emerald-600/50 hover:text-white">
                    <div class="flex items-center gap-3">
                        <i data-lucide="smartphone" class="w-4 h-4 text-emerald-400"></i>
                        <span>Driver PWA View</span>
                    </div>
                    <i data-lucide="external-link" class="w-3.5 h-3.5"></i>
                </a>
            </div>

            <!-- User Status & Sign Out -->
            <div class="p-3 border-t border-blue-900/60 bg-royal-950/40">
                <div @click="profileOpen = true" class="flex items-center gap-3 px-2 py-1.5 rounded-lg cursor-pointer hover:bg-blue-800/40 transition">
                    <div class="flex items-center justify-center w-8 h-8 font-bold text-white bg-blue-600 rounded-full shadow-inner ring-2 ring-blue-400/40"
                         x-text="(authUser?.name || 'A').charAt(0).toUpperCase()"></div>
                    <div class="flex-1 min-w-0 text-left">
                        <p class="text-xs font-semibold text-white truncate" x-text="authUser?.name || 'Admin User'"></p>
                        <p class="text-[10px] text-blue-300 truncate" x-text="(authUser?.role || 'Super Admin') + (authUser?.assigned_region && authUser.assigned_region !== 'All Regions' ? ' • ' + authUser.assigned_region : '')"></p>
                    </div>
                    <span class="w-2 h-2 rounded-full bg-emerald-400 ring-4 ring-emerald-400/20"></span>
                </div>

                <div class="mt-2 flex gap-1.5">
                    <button @click="settingsOpen = true" class="flex-1 flex items-center justify-center gap-1.5 px-2 py-1.5 text-[11px] font-medium text-blue-200 rounded-lg bg-white/5 hover:bg-blue-800/60 transition">
                        <i data-lucide="settings" class="w-3.5 h-3.5"></i>
                        <span>Settings</span>
                    </button>
                    <button @click="logout()" class="flex-1 flex items-center justify-center gap-1.5 px-2 py-1.5 text-[11px] font-bold text-rose-200 rounded-lg bg-rose-500/20 hover:bg-rose-600/40 border border-rose-400/30 transition">
                        <i data-lucide="log-out" class="w-3.5 h-3.5"></i>
                        <span>Sign Out</span>
                    </button>
                </div>
            </div>
        </aside>

        <!-- 2. MAIN CONTENT AREA -->
        <div class="flex flex-col flex-1 min-w-0 overflow-hidden bg-slate-50">
            <!-- Top Header Navbar -->
            <header class="flex items-center justify-between h-16 px-6 bg-white border-b border-slate-200">
                <div class="flex items-center gap-3">
                    <h2 class="text-lg font-bold text-slate-800">@yield('page_title', 'Dashboard')</h2>
                    <span x-show="authUser?.assigned_region && authUser.assigned_region !== 'All Regions'" x-cloak
                          class="px-2.5 py-0.5 text-[11px] font-bold text-indigo-800 bg-indigo-100 border border-indigo-200 rounded-full"
                          x-text="'Scoped: ' + authUser.assigned_region"></span>
                </div>

                <div class="flex items-center gap-3">
                    <!-- Quick Global School Search -->
                    <form @submit.prevent="if (globalSearch.trim()) window.location.href = '/schools?q=' + encodeURIComponent(globalSearch.trim())" class="relative w-60 hidden md:block">
                        <i data-lucide="search" class="absolute w-4 h-4 -translate-y-1/2 left-3 top-1/2 text-slate-400"></i>
                        <input type="text" x-model="globalSearch" placeholder="Search 9,734 schools or ID..."
                               class="w-full py-1.5 pl-9 pr-4 text-xs bg-slate-100 border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-royal-500 focus:bg-white transition" />
                    </form>

                    <!-- Messages / Live Driver Chat Button -->
                    <button @click="openMessages()" class="relative p-2 text-slate-500 transition rounded-lg hover:bg-slate-100 hover:text-slate-700" title="Live Driver Dispatch Chat">
                        <i data-lucide="message-square" class="w-4 h-4"></i>
                        <span x-show="chatMessages.length > 0" class="absolute -top-0.5 -right-0.5 min-w-[16px] h-4 px-1 bg-royal-600 text-white text-[9px] font-bold rounded-full flex items-center justify-center" x-text="chatMessages.length"></span>
                    </button>

                    <!-- Notifications Button -->
                    <button @click="notificationsOpen = true" class="relative p-2 text-slate-500 transition rounded-lg hover:bg-slate-100 hover:text-slate-700">
                        <i data-lucide="bell" class="w-4 h-4"></i>
                        <span class="absolute top-1.5 right-1.5 w-2 h-2 bg-rose-500 rounded-full ring-2 ring-white"></span>
                    </button>

                    <!-- Quick Primary Action -->
                    <a href="/routes" class="flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-white rounded-lg shadow-sm bg-royal-600 hover:bg-royal-700 transition">
                        <i data-lucide="route" class="w-3.5 h-3.5"></i>
                        <span>Plan Route</span>
                    </a>
                </div>
            </header>

            <!-- Main Scrollable Body -->
            <main class="flex-1 p-6 overflow-y-auto">
                @yield('content')
            </main>
        </div>
    </div>

    <!-- Settings Slide-over -->
    <div x-show="settingsOpen" x-cloak class="relative z-50">
        <div x-show="settingsOpen" x-transition.opacity class="fixed inset-0 bg-slate-900/40 backdrop-blur-xs" @click="settingsOpen = false"></div>
        <div class="fixed inset-y-0 right-0 flex max-w-full pl-10">
            <div x-show="settingsOpen" x-transition class="w-screen max-w-md bg-white shadow-2xl flex flex-col">
                <div class="flex items-center justify-between px-6 py-4 bg-royal-sidebar text-white">
                    <div class="flex items-center gap-2">
                        <i data-lucide="settings" class="w-5 h-5"></i>
                        <h3 class="text-sm font-bold">System Settings</h3>
                    </div>
                    <button @click="settingsOpen = false" class="text-blue-200 hover:text-white"><i data-lucide="x" class="w-5 h-5"></i></button>
                </div>
                <div class="p-6 space-y-6 flex-1 overflow-y-auto text-xs">
                    <div>
                        <h4 class="font-bold text-slate-400 uppercase tracking-wider mb-3">Routing &amp; Telemetry</h4>
                        <div class="space-y-3">
                            <label class="flex items-center justify-between cursor-pointer">
                                <span class="font-medium text-slate-700">OSRM Road-Snapped Routing</span>
                                <input type="checkbox" checked class="w-4 h-4 text-royal-600 rounded" />
                            </label>
                            <label class="flex items-center justify-between cursor-pointer">
                                <span class="font-medium text-slate-700">Live Driver Chat Sync (5s)</span>
                                <input type="checkbox" checked class="w-4 h-4 text-royal-600 rounded" />
                            </label>
                        </div>
                    </div>
                    <div class="border-t pt-4">
                        <h4 class="font-bold text-slate-400 uppercase tracking-wider mb-3">System Information</h4>
                        <div class="bg-slate-50 p-3 rounded-lg border border-slate-200 space-y-1">
                            <p class="text-slate-600"><span class="font-semibold">Hub:</span> Cebu Central Logistics Terminal</p>
                            <p class="text-slate-600"><span class="font-semibold">DepEd Dataset:</span> 9,734 Indexed Schools</p>
                            <p class="text-slate-600"><span class="font-semibold">Version:</span> GKE TMS v2.5 (Cloud-DB Ready)</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Notifications Modal -->
    <div x-show="notificationsOpen" x-cloak class="relative z-50">
        <div x-show="notificationsOpen" x-transition.opacity class="fixed inset-0 bg-slate-900/30" @click="notificationsOpen = false"></div>
        <div class="fixed inset-0 flex items-center justify-center p-4">
            <div x-show="notificationsOpen" x-transition class="w-full max-w-md bg-white rounded-xl shadow-2xl overflow-hidden border border-slate-200">
                <div class="flex items-center justify-between px-5 py-3.5 border-b border-slate-100 bg-slate-50">
                    <div class="flex items-center gap-2">
                        <i data-lucide="bell" class="w-4 h-4 text-royal-600"></i>
                        <h3 class="text-sm font-bold text-slate-800">Dispatch Notifications</h3>
                    </div>
                    <button @click="notificationsOpen = false" class="text-slate-400 hover:text-slate-600"><i data-lucide="x" class="w-4 h-4"></i></button>
                </div>
                <div class="divide-y divide-slate-100 max-h-96 overflow-y-auto text-xs">
                    <div class="p-4 hover:bg-slate-50 flex items-start gap-3">
                        <div class="p-2 bg-emerald-100 text-emerald-700 rounded-full"><i data-lucide="check-circle" class="w-4 h-4"></i></div>
                        <div>
                            <p class="font-bold text-slate-800">New Buenavista ES (130774) Verified</p>
                            <p class="text-slate-600">4 watermarked delivery photos + 3 signatory ID photos uploaded by Ramon Dela Cruz.</p>
                        </div>
                    </div>
                    <div class="p-4 hover:bg-slate-50 flex items-start gap-3">
                        <div class="p-2 bg-blue-100 text-blue-700 rounded-full"><i data-lucide="file-spreadsheet" class="w-4 h-4"></i></div>
                        <div>
                            <p class="font-bold text-slate-800">DepEd Masterlist Active</p>
                            <p class="text-slate-600">9,734 schools across 6 target GKE regions indexed and ready for Excel export.</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- LIVE SYNCED MESSAGES & DRIVER CHAT SLIDE-OVER -->
    <div x-show="messagesOpen" x-cloak class="relative z-50">
        <div x-show="messagesOpen" x-transition.opacity class="fixed inset-0 bg-slate-900/35" @click="messagesOpen = false"></div>
        <div class="fixed inset-y-0 right-0 flex max-w-full pl-10">
            <div x-show="messagesOpen" x-transition class="w-screen max-w-md bg-white shadow-2xl flex flex-col">
                <div class="flex items-center justify-between px-5 py-4 bg-royal-sidebar text-white">
                    <div class="flex items-center gap-2">
                        <i data-lucide="message-square" class="w-5 h-5 text-emerald-400"></i>
                        <div>
                            <h3 class="text-sm font-bold leading-tight">Live Driver Dispatch Chat</h3>
                            <p class="text-[10px] text-blue-200">Synced in real-time with Field Driver PWA (/driver/pwa)</p>
                        </div>
                    </div>
                    <button @click="messagesOpen = false" class="text-blue-200 hover:text-white"><i data-lucide="x" class="w-5 h-5"></i></button>
                </div>

                <!-- Messages Feed -->
                <div id="adminChatFeed" class="flex-1 p-4 overflow-y-auto space-y-3 bg-slate-50">
                    <template x-if="chatMessages.length === 0">
                        <p class="text-center text-xs text-slate-400 py-8">No messages yet. Send a message to field drivers below.</p>
                    </template>
                    <template x-for="m in chatMessages" :key="m.id">
                        <div class="flex flex-col" :class="m.sender_type === 'coordinator' ? 'items-end' : 'items-start'">
                            <div class="text-[10px] font-bold text-slate-500 mb-0.5 px-1"
                                 x-text="m.sender_name + ' • ' + (m.created_at || '')"></div>
                            <div class="max-w-[85%] px-3.5 py-2.5 rounded-2xl text-xs shadow-xs"
                                 :class="m.sender_type === 'coordinator'
                                     ? 'bg-royal-600 text-white rounded-br-sm'
                                     : 'bg-white border border-slate-200 text-slate-800 rounded-bl-sm'">
                                <p x-text="m.message"></p>
                            </div>
                        </div>
                    </template>
                </div>

                <!-- Reply Input Bar -->
                <form @submit.prevent="sendChatMessage" class="p-3 bg-white border-t border-slate-200 flex items-center gap-2">
                    <input type="text" x-model="newChatText" placeholder="Reply to Driver Ramon (LAU 3764)..."
                           class="flex-1 px-3 py-2 text-xs bg-slate-100 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-royal-500 focus:bg-white">
                    <button type="submit" :disabled="!newChatText.trim()"
                            class="px-3.5 py-2 bg-royal-600 hover:bg-royal-700 text-white rounded-xl text-xs font-bold flex items-center gap-1 disabled:opacity-40 transition">
                        <i data-lucide="send" class="w-3.5 h-3.5"></i>
                        <span>Send</span>
                    </button>
                </form>
            </div>
        </div>
    </div>

    <!-- Profile Slide-over -->
    <div x-show="profileOpen" x-cloak class="relative z-50">
        <div x-show="profileOpen" x-transition.opacity class="fixed inset-0 bg-slate-900/30" @click="profileOpen = false"></div>
        <div class="fixed inset-y-0 right-0 flex max-w-full pl-10">
            <div x-show="profileOpen" x-transition class="w-screen max-w-md bg-white shadow-2xl flex flex-col">
                <div class="flex items-center justify-between px-6 py-4 bg-royal-sidebar text-white">
                    <div class="flex items-center gap-2">
                        <i data-lucide="user-check" class="w-5 h-5"></i>
                        <h3 class="text-sm font-bold">My Profile &amp; Role Scope</h3>
                    </div>
                    <button @click="profileOpen = false" class="text-blue-200 hover:text-white"><i data-lucide="x" class="w-5 h-5"></i></button>
                </div>
                <div class="p-6 text-center border-b bg-gradient-to-b from-royal-50 to-white">
                    <div class="w-20 h-20 mx-auto font-black text-2xl text-white bg-royal-700 rounded-full flex items-center justify-center shadow-lg ring-4 ring-royal-200"
                         x-text="(authUser?.name || 'A').charAt(0).toUpperCase()"></div>
                    <h3 class="mt-3 text-base font-bold text-slate-800" x-text="authUser?.name || 'Admin User'"></h3>
                    <p class="text-xs font-semibold text-royal-600" x-text="authUser?.role || 'Super Admin'"></p>
                    <span class="inline-block px-2.5 py-0.5 mt-2 text-[10px] font-bold text-emerald-700 bg-emerald-100 rounded-full"
                          x-text="'● Scope: ' + (authUser?.assigned_region || 'All Regions')"></span>
                </div>
                <div class="p-6 space-y-4 flex-1 text-xs">
                    <div>
                        <label class="font-bold text-slate-400 uppercase tracking-wider block mb-1">Email</label>
                        <p class="font-semibold text-slate-700 font-mono" x-text="authUser?.email || 'admin@gke.ph'"></p>
                    </div>
                    <div>
                        <label class="font-bold text-slate-400 uppercase tracking-wider block mb-1">Contact Number</label>
                        <p class="font-semibold text-slate-700" x-text="authUser?.phone || '09950030850'"></p>
                    </div>
                    <div class="pt-4 border-t">
                        <button @click="logout()" class="w-full py-2.5 bg-rose-600 hover:bg-rose-700 text-white rounded-xl font-bold transition">
                            Sign Out of GKE Portal
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        function adminShell() {
            return {
                authUser: window.__GKE_USER__ || null,
                settingsOpen: false,
                notificationsOpen: false,
                messagesOpen: false,
                profileOpen: false,
                currentPath: window.location.pathname,
                globalSearch: '',
                chatMessages: [],
                newChatText: '',
                chatTimer: null,
                initShell() {
                    this.loadChatMessages();
                    this.chatTimer = setInterval(() => this.loadChatMessages(), 5000);
                    this.$nextTick(() => lucide.createIcons());
                },
                openMessages() {
                    this.messagesOpen = true;
                    this.loadChatMessages(true);
                    this.$nextTick(() => lucide.createIcons());
                },
                async loadChatMessages(scrollBottom = false) {
                    try {
                        const res = await fetch('/api/v1/messages');
                        if (res.ok) {
                            const data = await res.json();
                            this.chatMessages = data.messages || [];
                            if (scrollBottom) {
                                this.$nextTick(() => {
                                    const el = document.getElementById('adminChatFeed');
                                    if (el) el.scrollTop = el.scrollHeight;
                                });
                            }
                        }
                    } catch (_) {}
                },
                async sendChatMessage() {
                    const text = this.newChatText.trim();
                    if (!text) return;
                    this.newChatText = '';
                    const res = await fetch('/api/v1/messages', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({
                            sender_type: 'coordinator',
                            sender_name: this.authUser?.name || 'Coordinator',
                            sender_role: this.authUser?.role || 'Region Coordinator',
                            region: this.authUser?.assigned_region || 'Region XII',
                            message: text
                        })
                    });
                    if (res.ok) {
                        await this.loadChatMessages(true);
                    }
                },
                async logout() {
                    await fetch('/api/v1/auth/logout', { method: 'POST' });
                    window.location.href = '/login';
                }
            };
        }
        document.addEventListener('DOMContentLoaded', () => lucide.createIcons());
    </script>
</body>
</html>

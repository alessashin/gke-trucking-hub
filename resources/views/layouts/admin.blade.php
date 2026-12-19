<!DOCTYPE html>
<html lang="en" class="h-full bg-slate-50">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" href="/images/cleangkelogo.png">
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
        window.__GKE_PROJECT__ = {{ $activeProjectJson ?? 'null' }};
        window.__GKE_PROJECTS__ = {{ $projectsJson ?? '[]' }};
    </script>
</head>
<body class="h-full font-sans antialiased text-slate-800" x-data="adminShell()" x-init="initShell()">

    <div class="flex h-screen overflow-hidden">
        <!-- 1. LEFT SIDEBAR (Royal-blue aesthetic) -->
        <aside class="flex flex-col flex-shrink-0 w-64 text-white transition-all duration-300 bg-royal-sidebar shadow-xl">
            <!-- Brand Logo -->
            <div class="flex items-center gap-3 px-5 py-4 border-b border-blue-900/60 bg-royal-950/40">
                <div class="flex items-center justify-center w-10 h-10 rounded-full bg-white shadow-sm border border-white/35 overflow-hidden flex-shrink-0">
                    <img src="/images/cleangkelogo.png" alt="GKE Trucking Logo"
                         class="w-full h-full object-cover rounded-full"
                         onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">
                    <span class="hidden w-full h-full rounded-full bg-gradient-to-br from-blue-500 to-indigo-700 text-white font-black text-xs items-center justify-center">GKE</span>
                </div>
                <div class="min-w-0">
                    <h1 class="text-base font-bold tracking-tight text-white leading-tight">GKE Trucking</h1>
                    <p class="text-[11px] font-medium text-blue-200/80 truncate">Multi-Contract Logistics Hub</p>
                </div>
            </div>

            <!-- ACTIVE CONTRACT / PROJECT WORKSPACE SWITCHER (Top of Sidebar, above MAIN MENU) -->
            <div class="px-3 pt-3 pb-2.5 border-b border-blue-900/60 bg-royal-950/25 relative" @click.away="projectMenuOpen = false">
                <div class="flex items-center justify-between px-1 mb-1.5">
                    <span class="text-[9px] font-black tracking-wider text-blue-300/80 uppercase">Active Contract / Project</span>
                    <!--@perm:manage_users|manage_routes-->
                    <button x-show="canAny(['manage_users', 'manage_routes'])"
                            @click="openNewProjectModal()"
                            class="text-[10px] font-bold text-emerald-300 hover:text-emerald-200 flex items-center gap-0.5 transition"
                            title="Create a new delivery contract workspace">
                        <i data-lucide="plus" class="w-3 h-3"></i>
                        <span>New</span>
                    </button>
                    <!--/@perm-->
                </div>

                <button type="button" @click="projectMenuOpen = !projectMenuOpen"
                        class="w-full flex items-center justify-between gap-2 px-2.5 py-2 rounded-xl bg-blue-900/70 hover:bg-blue-800/80 border border-blue-700/70 text-left transition shadow-inner">
                    <div class="flex items-center gap-2 min-w-0">
                        <span class="px-1.5 py-0.5 rounded text-[10px] font-black tracking-wide uppercase flex-shrink-0"
                              :class="projectBadgeClass(activeProject?.code)"
                              x-text="activeProject?.code || 'SME2'"></span>
                        <div class="min-w-0">
                            <div class="text-xs font-bold text-white truncate" x-text="activeProject?.name || 'SME 2 - Science & Math Equipment'"></div>
                            <div class="text-[10px] text-blue-200/80 truncate"
                                 x-text="((activeProject?.school_count || 0).toLocaleString()) + ' schools • ' + (activeProject?.region_count || 0) + ' regions'"></div>
                        </div>
                    </div>
                    <i data-lucide="chevrons-up-down" class="w-4 h-4 text-blue-300 flex-shrink-0"></i>
                </button>

                <!-- Workspace Switcher Dropdown Popover -->
                <div x-show="projectMenuOpen" x-cloak x-transition
                     class="absolute left-3 right-3 top-full mt-1.5 z-50 bg-slate-900 border border-blue-700/80 rounded-xl shadow-2xl overflow-hidden">
                    <div class="px-3 py-2 bg-royal-950 border-b border-blue-900/70 text-[10px] font-black uppercase tracking-wider text-blue-300">
                        Switch Delivery Workspace (<span x-text="projects.length"></span>)
                    </div>
                    <div class="max-h-60 overflow-y-auto divide-y divide-slate-800/80">
                        <template x-for="proj in projects" :key="proj.id">
                            <button type="button" @click="switchProject(proj.id)"
                                    class="w-full px-3 py-2.5 text-left flex items-center justify-between gap-2 hover:bg-blue-800/50 transition"
                                    :class="Number(proj.id) === Number(activeProject?.id) ? 'bg-blue-900/60' : ''">
                                <div class="min-w-0">
                                    <div class="flex items-center gap-1.5">
                                        <span class="px-1.5 py-0.5 rounded text-[9px] font-black uppercase"
                                              :class="projectBadgeClass(proj.code)"
                                              x-text="proj.code"></span>
                                        <span class="text-xs font-bold text-white truncate" x-text="proj.name"></span>
                                    </div>
                                    <div class="text-[10px] text-blue-200/75 mt-0.5 truncate"
                                         x-text="(proj.school_count || 0).toLocaleString() + ' schools • ' + (proj.region_count || 0) + ' regions' + (proj.contract_no ? ' • ' + proj.contract_no : '')"></div>
                                </div>
                                <i x-show="Number(proj.id) === Number(activeProject?.id)" data-lucide="check" class="w-4 h-4 text-emerald-400 flex-shrink-0"></i>
                            </button>
                        </template>
                    </div>
                    <!--@perm:manage_users|manage_routes-->
                    <div x-show="canAny(['manage_users', 'manage_routes'])" class="p-2 bg-royal-950/90 border-t border-blue-900/70">
                        <button type="button" @click="projectMenuOpen = false; openNewProjectModal()"
                                class="w-full py-2 px-3 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold flex items-center justify-center gap-1.5 transition shadow-xs">
                            <i data-lucide="folder-plus" class="w-3.5 h-3.5"></i>
                            <span>+ New Project / Contract</span>
                        </button>
                    </div>
                    <!--/@perm-->
                </div>
            </div>

            <!-- Navigation Links -->
            <div class="flex-1 px-3 py-3.5 space-y-1 overflow-y-auto custom-scrollbar">
                <!--@perm:view_dashboard|manage_vehicles|manage_shipments|view_messages-->
                <div class="px-3 pb-2 text-[10px] font-semibold tracking-wider text-blue-300/70 uppercase">Main Menu</div>
                <!--/@perm-->

                <!--@perm:view_dashboard-->
                <a x-show="can('view_dashboard')" href="/dashboard" class="flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-medium transition-colors hover:bg-blue-800/60 hover:text-white"
                   :class="currentPath === '/dashboard' || currentPath === '/' ? 'bg-royal-600 text-white shadow-sm font-semibold' : 'text-blue-100/90'">
                    <i data-lucide="layout-dashboard" class="w-4 h-4"></i>
                    <span>Dashboard</span>
                </a>
                <!--/@perm-->

                <!--@perm:view_dashboard|manage_vehicles-->
                <a x-show="canAny(['view_dashboard', 'manage_vehicles'])" href="/tracking" class="flex items-center justify-between px-3 py-2.5 rounded-lg text-sm font-medium transition-colors hover:bg-blue-800/60 hover:text-white"
                   :class="currentPath.includes('/tracking') ? 'bg-royal-600 text-white shadow-sm font-semibold' : 'text-blue-100/90'">
                    <div class="flex items-center gap-3">
                        <i data-lucide="map-pin" class="w-4 h-4"></i>
                        <span>Live Tracking</span>
                    </div>
                    <span class="px-1.5 py-0.5 text-[10px] font-bold tracking-wider text-blue-200 uppercase bg-blue-500/30 rounded border border-blue-400/40 animate-pulse">Live</span>
                </a>
                <!--/@perm-->

                <!--@perm:manage_shipments-->
                <a x-show="can('manage_shipments')" href="/shipments" class="flex items-center justify-between px-3 py-2.5 rounded-lg text-sm font-medium transition-colors hover:bg-blue-800/60 hover:text-white"
                   :class="currentPath.includes('/shipments') ? 'bg-royal-600 text-white shadow-sm font-semibold' : 'text-blue-100/90'">
                    <div class="flex items-center gap-3">
                        <i data-lucide="package-search" class="w-4 h-4"></i>
                        <span>Shipments</span>
                    </div>
                </a>
                <!--/@perm-->

                <!--@perm:view_messages-->
                <a x-show="can('view_messages')" href="/messages" class="flex items-center justify-between px-3 py-2.5 rounded-lg text-sm font-medium transition-colors hover:bg-blue-800/60 hover:text-white"
                   :class="currentPath.startsWith('/messages') ? 'bg-royal-600 text-white shadow-sm font-semibold' : 'text-blue-100/90'">
                    <div class="flex items-center gap-3">
                        <i data-lucide="messages-square" class="w-4 h-4 text-sky-300"></i>
                        <span>Operations Chat</span>
                    </div>
                    <span x-show="chatTotalUnread > 0" x-cloak
                          class="px-1.5 py-0.5 min-w-[18px] text-center text-[10px] font-black text-white bg-rose-500 rounded-full"
                          x-text="chatTotalUnread"></span>
                    <span x-show="chatTotalUnread === 0"
                          class="px-1.5 py-0.5 text-[9px] font-bold text-emerald-200 bg-emerald-500/25 rounded border border-emerald-400/30"
                          x-text="chatOnlineCount + ' On'"></span>
                </a>
                <!--/@perm-->

                <!--@perm:manage_routes|view_dashboard|manage_shipments|view_pod_audit|export_reports-->
                <div class="pt-4 px-3 pb-2 text-[10px] font-semibold tracking-wider text-blue-300/70 uppercase">DepEd Operations</div>
                <!--/@perm-->

                <!--@perm:manage_routes-->
                <a x-show="can('manage_routes')" href="/routes" class="flex items-center justify-between px-3 py-2.5 rounded-lg text-sm font-medium transition-colors hover:bg-blue-800/60 hover:text-white"
                   :class="currentPath.includes('/routes') ? 'bg-royal-600 text-white shadow-sm font-semibold' : 'text-blue-100/90'">
                    <div class="flex items-center gap-3">
                        <i data-lucide="route" class="w-4 h-4 text-emerald-400"></i>
                        <span>Route Planner</span>
                    </div>
                    <span class="px-1.5 py-0.5 text-[9px] font-bold text-emerald-200 bg-emerald-500/30 rounded border border-emerald-400/30">Roads</span>
                </a>
                <!--/@perm-->

                <!--@perm:view_dashboard|manage_routes|manage_shipments-->
                <a x-show="canAny(['view_dashboard', 'manage_routes', 'manage_shipments'])" href="/schools" class="flex items-center justify-between px-3 py-2.5 rounded-lg text-sm font-medium transition-colors hover:bg-blue-800/60 hover:text-white"
                   :class="currentPath.includes('/schools') ? 'bg-royal-600 text-white shadow-sm font-semibold' : 'text-blue-100/90'">
                    <div class="flex items-center gap-3">
                        <i data-lucide="school" class="w-4 h-4"></i>
                        <span>School Directory</span>
                    </div>
                    <span class="px-1.5 py-0.5 text-[9px] font-bold text-blue-100 bg-blue-500/30 rounded"
                          x-text="(activeProject?.school_count || 0).toLocaleString()"></span>
                </a>
                <!--/@perm-->

                <!--@perm:view_pod_audit-->
                <a x-show="can('view_pod_audit')" href="/pod-audit" class="flex items-center justify-between px-3 py-2.5 rounded-lg text-sm font-medium transition-colors hover:bg-blue-800/60 hover:text-white"
                   :class="currentPath.includes('/pod-audit') ? 'bg-royal-600 text-white shadow-sm font-semibold' : 'text-blue-100/90'">
                    <div class="flex items-center gap-3">
                        <i data-lucide="camera" class="w-4 h-4"></i>
                        <span>POD Photo Audit</span>
                    </div>
                    <span class="px-2 py-0.5 text-[10px] font-bold text-amber-900 bg-amber-400 rounded-full">Review</span>
                </a>
                <!--/@perm-->

                <!--@perm:view_pod_audit-->
                <a x-show="can('view_pod_audit')" href="/admin/photo-archive" class="flex items-center justify-between px-3 py-2.5 rounded-lg text-sm font-medium transition-colors hover:bg-blue-800/60 hover:text-white"
                   :class="currentPath.includes('/photo-archive') ? 'bg-royal-600 text-white shadow-sm font-semibold' : 'text-blue-100/90'">
                    <div class="flex items-center gap-3">
                        <i data-lucide="folder-archive" class="w-4 h-4"></i>
                        <span>Photo Archive</span>
                    </div>
                    <span class="px-1.5 py-0.5 text-[9px] font-bold text-blue-100 bg-blue-500/30 rounded">ZIP</span>
                </a>
                <!--/@perm-->

                <!--@perm:view_pod_audit|manage_shipments-->
                <a x-show="canAny(['view_pod_audit', 'manage_shipments'])" href="/iar-custody" class="flex items-center justify-between px-3 py-2.5 rounded-lg text-sm font-medium transition-colors hover:bg-blue-800/60 hover:text-white"
                   :class="currentPath.includes('/iar-custody') ? 'bg-royal-600 text-white shadow-sm font-semibold' : 'text-blue-100/90'">
                    <div class="flex items-center gap-3">
                        <i data-lucide="file-check-2" class="w-4 h-4"></i>
                        <span>IAR Chain-of-Custody</span>
                    </div>
                    <span class="w-2 h-2 rounded-full bg-emerald-400"></span>
                </a>
                <!--/@perm-->

                <!--@perm:export_reports-->
                <a x-show="can('export_reports')" href="/reports/pdf-collage" class="flex items-center justify-between px-3 py-2.5 rounded-lg text-sm font-medium transition-colors hover:bg-blue-800/60 hover:text-white"
                   :class="currentPath.startsWith('/reports/pdf-collage') ? 'bg-royal-600 text-white shadow-sm font-semibold' : 'text-blue-100/90'">
                    <div class="flex items-center gap-3">
                        <i data-lucide="file-text" class="w-4 h-4"></i>
                        <span>PDF Collage Reports</span>
                    </div>
                    <span class="px-1.5 py-0.5 text-[9px] font-bold text-blue-100 bg-blue-500/30 rounded">2-Pg</span>
                </a>
                <!--/@perm-->

                <!--@perm:manage_vehicles|manage_routes|manage_shipments|manage_users-->
                <div class="pt-4 px-3 pb-2 text-[10px] font-semibold tracking-wider text-blue-300/70 uppercase">Fleet &amp; Administration</div>
                <!--/@perm-->

                <!--@perm:manage_vehicles-->
                <a x-show="can('manage_vehicles')" href="/vehicles" class="flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-medium transition-colors hover:bg-blue-800/60 hover:text-white"
                   :class="currentPath === '/fleet' || currentPath === '/vehicles' ? 'bg-royal-600 text-white shadow-sm font-semibold' : 'text-blue-100/90'">
                    <i data-lucide="truck" class="w-4 h-4"></i>
                    <span>Vehicles</span>
                </a>
                <!--/@perm-->

                <!--@perm:manage_vehicles-->
                <a x-show="can('manage_vehicles')" href="/maintenance" class="flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-medium transition-colors hover:bg-blue-800/60 hover:text-white"
                   :class="currentPath.startsWith('/maintenance') ? 'bg-royal-600 text-white shadow-sm font-semibold' : 'text-blue-100/90'">
                    <i data-lucide="wrench" class="w-4 h-4 text-amber-300"></i>
                    <span>Maintenance</span>
                </a>
                <!--/@perm-->

                <!--@perm:manage_vehicles|manage_routes|manage_shipments-->
                <a x-show="canAny(['manage_vehicles', 'manage_routes', 'manage_shipments'])" href="/drivers" class="flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-medium transition-colors hover:bg-blue-800/60 hover:text-white"
                   :class="currentPath.startsWith('/drivers') ? 'bg-royal-600 text-white shadow-sm font-semibold' : 'text-blue-100/90'">
                    <i data-lucide="users" class="w-4 h-4"></i>
                    <span>Drivers</span>
                </a>
                <!--/@perm-->

                <!--@perm:manage_users-->
                <a x-show="can('manage_users')" href="/admin/users" class="flex items-center justify-between px-3 py-2.5 rounded-lg text-sm font-medium transition-colors hover:bg-blue-800/60 hover:text-white"
                   :class="currentPath.includes('/admin/users') ? 'bg-royal-600 text-white shadow-sm font-semibold' : 'text-blue-100/90'">
                    <div class="flex items-center gap-3">
                        <i data-lucide="database" class="w-4 h-4 text-sky-300"></i>
                        <span>Users &amp; Database</span>
                    </div>
                    <span class="px-1.5 py-0.5 text-[9px] font-bold text-sky-200 bg-sky-500/30 rounded">Admin</span>
                </a>
                <!--/@perm-->

                <!--@perm:manage_routes|manage_shipments|manage_vehicles-->
                <div class="pt-4 px-3 pb-2 text-[10px] font-semibold tracking-wider text-blue-300/70 uppercase">Mobile Field App</div>

                <a x-show="canAny(['manage_routes', 'manage_shipments', 'manage_vehicles'])" href="/driver/pwa" target="_blank" class="flex items-center justify-between px-3 py-2.5 rounded-lg text-sm font-medium transition-all bg-emerald-600/30 border border-emerald-500/40 text-emerald-200 hover:bg-emerald-600/50 hover:text-white">
                    <div class="flex items-center gap-3">
                        <i data-lucide="smartphone" class="w-4 h-4 text-emerald-400"></i>
                        <span>Driver Portal</span>
                    </div>
                    <i data-lucide="external-link" class="w-3.5 h-3.5"></i>
                </a>
                <!--/@perm-->
            </div>

            <!-- User Status & Sign Out -->
            <div class="p-3 border-t border-blue-900/60 bg-royal-950/40">
                <div @click="profileOpen = true" class="flex items-center gap-3 px-2 py-1.5 rounded-lg cursor-pointer hover:bg-blue-800/40 transition">
                    <div class="flex items-center justify-center w-8 h-8 font-bold text-white bg-blue-600 rounded-full shadow-inner ring-2 ring-blue-400/40"
                         x-text="(authUser?.name || 'A').charAt(0).toUpperCase()"></div>
                    <div class="flex-1 min-w-0 text-left">
                        <p class="text-xs font-semibold text-white truncate" x-text="authUser?.name || 'Admin User'"></p>
                        <p class="text-[10px] text-blue-300 truncate" x-text="(authUser?.role_title || authUser?.role || 'Super Admin') + (authUser?.assigned_region && authUser.assigned_region !== 'All Regions' ? ' • ' + authUser.assigned_region : '')"></p>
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
                <div class="flex items-center gap-2.5 min-w-0">
                    <h2 class="text-lg font-bold text-slate-800 truncate">@yield('page_title', 'Dashboard')</h2>
                    <span x-show="activeProject" x-cloak
                          class="hidden sm:inline-flex items-center gap-1.5 px-2.5 py-0.5 text-[11px] font-bold text-royal-800 bg-royal-50 border border-royal-200 rounded-full flex-shrink-0">
                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                        <span x-text="(activeProject?.code || '') + ' • ' + (activeProject?.name || '')"></span>
                    </span>
                    <span x-show="authUser?.assigned_region && authUser.assigned_region !== 'All Regions'" x-cloak
                          class="px-2.5 py-0.5 text-[11px] font-bold text-indigo-800 bg-indigo-100 border border-indigo-200 rounded-full flex-shrink-0"
                          x-text="'Scoped: ' + authUser.assigned_region"></span>
                </div>

                <div class="flex items-center gap-3">
                    <!-- Quick Global School Search -->
                    <!--@perm:view_dashboard|manage_routes|manage_shipments-->
                    <form x-show="canAny(['view_dashboard', 'manage_routes', 'manage_shipments'])" @submit.prevent="if (globalSearch.trim()) window.location.href = '/schools?q=' + encodeURIComponent(globalSearch.trim())" class="relative w-60 hidden md:block">
                        <i data-lucide="search" class="absolute w-4 h-4 -translate-y-1/2 left-3 top-1/2 text-slate-400"></i>
                        <input type="text" x-model="globalSearch" :placeholder="'Search ' + (activeProject?.code || 'project') + ' schools or ID...'"
                               class="w-full py-1.5 pl-9 pr-4 text-xs bg-slate-100 border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-royal-500 focus:bg-white transition" />
                    </form>
                    <!--/@perm-->

                    <!-- Messages / Operations Chat Drawer Button -->
                    <!--@perm:view_messages-->
                    <button x-show="can('view_messages')" @click="openMessages()" class="relative p-2 text-slate-500 transition rounded-lg hover:bg-slate-100 hover:text-slate-700" title="Operations Chat & Live Dispatch Messenger">
                        <i data-lucide="message-square" class="w-4 h-4"></i>
                        <span x-show="chatTotalUnread > 0" x-cloak class="absolute -top-0.5 -right-0.5 min-w-[16px] h-4 px-1 bg-rose-600 text-white text-[9px] font-black rounded-full flex items-center justify-center" x-text="chatTotalUnread"></span>
                        <span x-show="chatTotalUnread === 0" class="absolute top-1.5 right-1.5 w-2 h-2 bg-emerald-500 rounded-full ring-2 ring-white"></span>
                    </button>
                    <!--/@perm-->

                    <!-- Notifications Drawer Button -->
                    <button @click="openNotifications()" class="relative p-2 text-slate-500 transition rounded-lg hover:bg-slate-100 hover:text-slate-700" title="Notifications">
                        <i data-lucide="bell" class="w-4 h-4"></i>
                        <span x-show="notificationBadgeCount > 0" x-cloak
                              class="absolute -top-0.5 -right-0.5 min-w-[16px] h-4 px-1 bg-rose-600 text-white text-[9px] font-black rounded-full flex items-center justify-center"
                              x-text="notificationBadgeCount"></span>
                        <span x-show="notificationBadgeCount === 0"
                              class="absolute top-1.5 right-1.5 w-2 h-2 bg-slate-300 rounded-full ring-2 ring-white"></span>
                    </button>

                    <!-- Quick Primary Action -->
                    <!--@perm:manage_routes-->
                    <a x-show="can('manage_routes')" href="/routes" class="flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-white rounded-lg shadow-sm bg-royal-600 hover:bg-royal-700 transition">
                        <i data-lucide="route" class="w-3.5 h-3.5"></i>
                        <span>Plan Route</span>
                    </a>
                    <!--/@perm-->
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
                        <h4 class="font-bold text-slate-400 uppercase tracking-wider mb-3">Routing &amp; Sync</h4>
                        <div class="space-y-3">
                            <label class="flex items-center justify-between cursor-pointer">
                                <span class="font-medium text-slate-700">Road-Snapped Routing</span>
                                <input type="checkbox" checked class="w-4 h-4 text-royal-600 rounded" />
                            </label>
                            <label class="flex items-center justify-between cursor-pointer">
                                <span class="font-medium text-slate-700">Live Driver Chat Sync</span>
                                <input type="checkbox" checked class="w-4 h-4 text-royal-600 rounded" />
                            </label>
                        </div>
                    </div>
                    <div class="border-t pt-4">
                        <h4 class="font-bold text-slate-400 uppercase tracking-wider mb-3">Hub Information</h4>
                        <div class="bg-slate-50 p-3 rounded-lg border border-slate-200 space-y-1">
                            <p class="text-slate-600"><span class="font-semibold">Headquarters:</span> Cebu City HQ</p>
                            <p class="text-slate-600"><span class="font-semibold">Mindanao Hub:</span> Brgy. Tiguman, Digos City</p>
                            <p class="text-slate-600"><span class="font-semibold">Portal:</span> GKE Logistics Hub</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- RIGHT-ALIGNED TOAST NOTIFICATION STACK (Never blocks workspace center) -->
    <div aria-live="polite"
         class="fixed top-20 right-5 z-[60] flex flex-col gap-2.5 w-full max-w-sm pointer-events-none">
        <template x-for="t in toasts" :key="t.id">
            <div x-transition:enter="transform transition ease-out duration-250"
                 x-transition:enter-start="translate-x-full opacity-0"
                 x-transition:enter-end="translate-x-0 opacity-100"
                 x-transition:leave="transform transition ease-in duration-200"
                 x-transition:leave-start="translate-x-0 opacity-100"
                 x-transition:leave-end="translate-x-full opacity-0"
                 class="pointer-events-auto rounded-xl shadow-xl border bg-white p-3.5 flex items-start gap-3 text-xs"
                 :class="{
                     'border-emerald-300 border-l-4 border-l-emerald-500': t.type === 'success',
                     'border-rose-300 border-l-4 border-l-rose-500': t.type === 'error',
                     'border-amber-300 border-l-4 border-l-amber-500': t.type === 'warning',
                     'border-royal-300 border-l-4 border-l-royal-600': t.type === 'info'
                 }">
                <div class="w-7 h-7 rounded-full flex items-center justify-center flex-shrink-0 mt-0.5"
                     :class="{
                         'bg-emerald-100 text-emerald-700': t.type === 'success',
                         'bg-rose-100 text-rose-700': t.type === 'error',
                         'bg-amber-100 text-amber-800': t.type === 'warning',
                         'bg-royal-100 text-royal-700': t.type === 'info'
                     }">
                    <span x-text="t.type === 'success' ? '✓' : (t.type === 'error' ? '!' : (t.type === 'warning' ? '⚠' : 'i'))" class="font-black text-xs"></span>
                </div>
                <div class="flex-1 min-w-0">
                    <div x-show="t.title" class="font-black text-slate-900 leading-snug" x-text="t.title"></div>
                    <p class="text-slate-600 leading-relaxed mt-0.5 break-words" x-text="t.message"></p>
                </div>
                <button type="button" @click="dismissToast(t.id)"
                        class="text-slate-400 hover:text-slate-700 font-black text-sm leading-none p-0.5 flex-shrink-0">&times;</button>
            </div>
        </template>
    </div>

    <!-- RIGHT-SIDE NOTIFICATIONS SLIDE-IN DRAWER (Matching Operations Chat panel style) -->
    <div x-show="notificationsOpen" x-cloak class="relative z-50">
        <div x-show="notificationsOpen" x-transition.opacity class="fixed inset-0 bg-slate-900/40" @click="notificationsOpen = false"></div>
        <div class="fixed inset-y-0 right-0 flex max-w-full pl-8">
            <div x-show="notificationsOpen"
                 x-transition:enter="transform transition ease-out duration-250"
                 x-transition:enter-start="translate-x-full"
                 x-transition:enter-end="translate-x-0"
                 x-transition:leave="transform transition ease-in duration-200"
                 x-transition:leave-start="translate-x-0"
                 x-transition:leave-end="translate-x-full"
                 class="w-screen max-w-md bg-white shadow-2xl flex flex-col">
                <!-- Drawer Header -->
                <div class="flex items-center justify-between px-5 py-4 bg-royal-sidebar text-white">
                    <div class="flex items-center gap-2.5 min-w-0">
                        <div class="w-8 h-8 rounded-lg bg-blue-600/70 border border-blue-400/40 flex items-center justify-center flex-shrink-0">
                            <i data-lucide="bell" class="w-4 h-4 text-amber-300"></i>
                        </div>
                        <div class="min-w-0">
                            <h3 class="text-sm font-black leading-tight truncate">Notifications</h3>
                            <p class="text-[10px] text-blue-200 truncate"
                               x-text="(notificationBadgeCount > 0 ? notificationBadgeCount + ' unread alert(s)' : 'All caught up') + ' • ' + (activeProject?.code || 'Active Contract')"></p>
                        </div>
                    </div>
                    <div class="flex items-center gap-2 flex-shrink-0">
                        <button type="button" x-show="systemNotifications.some(n => !n.read)" @click="markAllSystemNotificationsRead()"
                                class="px-2 py-1 rounded-lg bg-white/15 hover:bg-white/25 text-[10px] font-bold text-white transition">
                            Mark read
                        </button>
                        <button type="button" @click="notificationsOpen = false" class="p-1 text-blue-200 hover:text-white">
                            <i data-lucide="x" class="w-5 h-5"></i>
                        </button>
                    </div>
                </div>

                <!-- Drawer Scrollable Body -->
                <div class="flex-1 overflow-y-auto divide-y divide-slate-200 bg-slate-50/60">
                    <!-- Priority / Urgent Alerts Section -->
                    <div x-show="can('view_messages')" class="p-4 bg-white">
                        <div class="flex items-center justify-between mb-2.5">
                            <span class="text-[10px] font-black uppercase tracking-wider text-rose-700 flex items-center gap-1.5">
                                <i data-lucide="alert-triangle" class="w-3.5 h-3.5"></i>
                                <span>Important / Priority Alerts</span>
                            </span>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-black"
                                  :class="chatPriorityUnread > 0 ? 'bg-rose-600 text-white' : 'bg-slate-100 text-slate-600'"
                                  x-text="chatPriorityUnread > 0 ? (chatPriorityUnread + ' Unread') : chatPriorityMessages.length"></span>
                        </div>

                        <div x-show="chatPriorityMessages.length === 0" class="p-3 rounded-xl bg-slate-50 border border-slate-200/80 text-xs text-slate-500">
                            No urgent delay reports, roadblocks, or flagged deliveries right now.
                        </div>

                        <div x-show="chatPriorityMessages.length > 0" class="space-y-2">
                            <template x-for="pm in chatPriorityMessages.slice(0, 8)" :key="'notif-' + pm.id">
                                <a :href="pm.link || '/messages'"
                                   @click="notificationsOpen = false"
                                   class="block p-3 rounded-xl border transition hover:shadow-xs"
                                   :class="pm.is_unread ? 'bg-rose-50/70 border-rose-200 hover:bg-rose-50' : 'bg-white border-slate-200 hover:bg-slate-50'">
                                    <div class="flex items-center justify-between gap-2 mb-1">
                                        <div class="flex items-center gap-1.5 min-w-0">
                                            <span x-show="pm.is_unread" class="w-2 h-2 rounded-full bg-rose-600 flex-shrink-0"></span>
                                            <span class="px-1.5 py-0.5 rounded text-[9px] font-black uppercase"
                                                  :class="pm.priority_severity === 'critical' ? 'bg-rose-100 text-rose-800' : 'bg-amber-100 text-amber-900'"
                                                  x-text="(pm.priority_icon || '⚠️') + ' ' + pm.priority_tag"></span>
                                            <span x-show="pm.region && pm.region !== 'All Regions'"
                                                  class="text-[10px] font-bold text-royal-700 truncate" x-text="pm.region"></span>
                                        </div>
                                        <span class="text-[10px] font-mono text-slate-400 flex-shrink-0" x-text="formatChatTime(pm.created_at)"></span>
                                    </div>
                                    <p class="text-xs text-slate-800 line-clamp-2" :class="pm.is_unread ? 'font-bold' : ''" x-text="pm.message"></p>
                                    <div class="mt-1 text-[10px] text-slate-500 flex items-center justify-between">
                                        <span x-text="(pm.sender_name || 'Operations') + ' • ' + (pm.channel_name || '')"></span>
                                        <span class="font-bold text-royal-700">Open &rarr;</span>
                                    </div>
                                </a>
                            </template>
                        </div>
                    </div>

                    <!-- Recent Activity & System Notices -->
                    <div class="p-4">
                        <div class="flex items-center justify-between mb-2.5">
                            <span class="text-[10px] font-black uppercase tracking-wider text-slate-500">Recent Updates</span>
                            <span class="text-[10px] font-semibold text-slate-400" x-text="systemNotifications.length + ' item(s)'"></span>
                        </div>
                        <div x-show="systemNotifications.length === 0" class="p-4 rounded-xl bg-white border border-slate-200/80 text-center text-xs text-slate-400">
                            Actions you take (saved vehicles, dispatched shipments, imports) will appear here.
                        </div>
                        <div x-show="systemNotifications.length > 0" class="space-y-2">
                            <template x-for="n in systemNotifications" :key="n.id">
                                <div class="p-3 rounded-xl bg-white border border-slate-200/90 flex items-start gap-2.5 text-xs">
                                    <div class="w-6 h-6 rounded-full flex items-center justify-center flex-shrink-0 mt-0.5 text-[11px] font-black"
                                         :class="{
                                             'bg-emerald-100 text-emerald-700': n.type === 'success',
                                             'bg-rose-100 text-rose-700': n.type === 'error',
                                             'bg-amber-100 text-amber-800': n.type === 'warning',
                                             'bg-royal-100 text-royal-700': n.type === 'info'
                                         }"
                                         x-text="n.type === 'success' ? '✓' : (n.type === 'error' ? '!' : (n.type === 'warning' ? '⚠' : 'i'))"></div>
                                    <div class="flex-1 min-w-0">
                                        <div class="flex items-center justify-between gap-2">
                                            <span class="font-bold text-slate-900 truncate" x-text="n.title || 'Update'"></span>
                                            <span class="text-[10px] font-mono text-slate-400 flex-shrink-0" x-text="formatChatTime(n.created_at)"></span>
                                        </div>
                                        <p class="text-slate-600 mt-0.5 break-words" x-text="n.message"></p>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- MESSENGER-STYLE OPERATIONS CHAT SLIDE-OVER DRAWER -->
    <div x-show="messagesOpen" x-cloak class="relative z-50">
        <div x-show="messagesOpen" x-transition.opacity class="fixed inset-0 bg-slate-900/40" @click="messagesOpen = false"></div>
        <div class="fixed inset-y-0 right-0 flex max-w-full pl-8">
            <div x-show="messagesOpen"
                 x-transition:enter="transform transition ease-out duration-250"
                 x-transition:enter-start="translate-x-full"
                 x-transition:enter-end="translate-x-0"
                 x-transition:leave="transform transition ease-in duration-200"
                 x-transition:leave-start="translate-x-0"
                 x-transition:leave-end="translate-x-full"
                 class="w-screen max-w-lg bg-white shadow-2xl flex flex-col">
                <!-- Drawer Header -->
                <div class="flex items-center justify-between px-4 py-3.5 bg-royal-sidebar text-white">
                    <div class="flex items-center gap-2.5 min-w-0">
                        <div class="w-8 h-8 rounded-lg bg-blue-600/70 border border-blue-400/40 flex items-center justify-center flex-shrink-0">
                            <i data-lucide="messages-square" class="w-4 h-4 text-emerald-300"></i>
                        </div>
                        <div class="min-w-0">
                            <h3 class="text-sm font-black leading-tight truncate">Operations Chat Messenger</h3>
                            <p class="text-[10px] text-blue-200 truncate"
                               x-text="chatOnlineCount + ' Active Now • ' + (activeProject?.code || 'SME2') + ' Workspace'"></p>
                        </div>
                    </div>
                    <div class="flex items-center gap-1.5 flex-shrink-0">
                        <a :href="drawerActiveChannel ? ('/messages?channel=' + drawerActiveChannel.id) : '/messages'"
                           class="px-2.5 py-1 rounded-lg bg-white/15 hover:bg-white/25 text-[10px] font-bold text-white flex items-center gap-1 transition">
                            <i data-lucide="maximize-2" class="w-3 h-3"></i>
                            <span>Full View</span>
                        </a>
                        <button @click="messagesOpen = false" class="p-1 text-blue-200 hover:text-white"><i data-lucide="x" class="w-5 h-5"></i></button>
                    </div>
                </div>

                <!-- Active Now Avatar Strip -->
                <div class="px-4 py-2.5 bg-slate-50 border-b border-slate-200">
                    <div class="flex items-center justify-between mb-1.5">
                        <span class="text-[9px] font-black uppercase tracking-wider text-slate-400">Active Now (Click to DM)</span>
                        <span class="text-[10px] font-bold text-emerald-700" x-text="chatOnlineCount + ' Online'"></span>
                    </div>
                    <div class="flex items-center gap-2 overflow-x-auto pb-0.5">
                        <template x-for="u in chatOnlineUsers" :key="'dr-u-' + u.id">
                            <button type="button"
                                    @click="if (Number(u.id) !== Number(authUser?.id)) startDrawerDm(u.id)"
                                    class="flex flex-col items-center w-12 flex-shrink-0"
                                    :title="u.name + ' (' + u.role_badge + ')'">
                                <div class="relative">
                                    <div class="w-8 h-8 rounded-full bg-royal-700 text-white text-[10px] font-black flex items-center justify-center"
                                         x-text="(u.name || 'U').charAt(0).toUpperCase()"></div>
                                    <span class="absolute bottom-0 right-0 w-2.5 h-2.5 rounded-full border-2 border-white"
                                          :class="u.is_online ? 'bg-emerald-500' : 'bg-slate-300'"></span>
                                </div>
                                <span class="text-[9px] font-semibold text-slate-600 truncate w-full text-center mt-0.5"
                                      x-text="(u.name || '').split(' ')[0]"></span>
                            </button>
                        </template>
                    </div>
                </div>

                <!-- Important / Priority Messages Banner inside Chat Drawer -->
                <div x-show="chatPriorityMessages.length > 0" x-cloak
                     class="px-3 py-2 bg-rose-50/90 border-b border-rose-200 space-y-1.5">
                    <div class="flex items-center justify-between text-[10px] font-black uppercase tracking-wider text-rose-800">
                        <span class="flex items-center gap-1">
                            <i data-lucide="alert-triangle" class="w-3 h-3"></i>
                            <span>Important / Priority Messages</span>
                        </span>
                        <span class="px-1.5 py-0.5 rounded-full bg-rose-600 text-white text-[9px]"
                              x-text="chatPriorityUnread > 0 ? (chatPriorityUnread + ' Unread') : chatPriorityMessages.length"></span>
                    </div>
                    <div class="flex items-center gap-1.5 overflow-x-auto pb-0.5">
                        <template x-for="pm in chatPriorityMessages.slice(0, 5)" :key="'dr-pm-' + pm.id">
                            <button type="button" @click="openDrawerPriority(pm)"
                                    class="px-2.5 py-1 rounded-lg bg-white border text-left flex items-center gap-1.5 text-[10px] font-bold flex-shrink-0 max-w-[220px] hover:bg-rose-100/60 transition"
                                    :class="pm.is_unread ? 'border-rose-400 text-rose-900' : 'border-rose-200 text-slate-700'">
                                <span x-show="pm.is_unread" class="w-1.5 h-1.5 rounded-full bg-rose-600 flex-shrink-0"></span>
                                <span x-text="pm.priority_icon || '⚠️'"></span>
                                <span class="truncate" x-text="pm.priority_tag + ': ' + pm.message"></span>
                            </button>
                        </template>
                    </div>
                </div>

                <!-- Channel Tabs & Pill Switcher (Pinned GCs + DMs) -->
                <div class="px-3 py-2 bg-white border-b border-slate-200 space-y-2">
                    <div class="flex items-center gap-1.5 text-[11px] font-bold">
                        <button type="button" @click="drawerListTab = 'groups'"
                                class="flex-1 py-1.5 rounded-lg transition"
                                :class="drawerListTab === 'groups' ? 'bg-royal-700 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200'">
                            Group Chats (<span x-text="chatGroupChannels.length"></span>)
                        </button>
                        <button type="button" @click="drawerListTab = 'direct'"
                                class="flex-1 py-1.5 rounded-lg transition"
                                :class="drawerListTab === 'direct' ? 'bg-royal-700 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200'">
                            Direct Messages (<span x-text="chatDirectChannels.length"></span>)
                        </button>
                    </div>

                    <div class="flex items-center gap-1.5 overflow-x-auto pb-0.5">
                        <template x-for="ch in (drawerListTab === 'groups' ? chatGroupChannels : chatDirectChannels)" :key="'dr-ch-' + ch.id">
                            <button type="button" @click="selectDrawerChannel(ch)"
                                    class="px-2.5 py-1 rounded-full text-[11px] font-bold whitespace-nowrap flex items-center gap-1.5 border transition flex-shrink-0"
                                    :class="Number(drawerActiveChannel?.id) === Number(ch.id)
                                        ? 'bg-royal-600 text-white border-royal-600 shadow-xs'
                                        : 'bg-slate-50 text-slate-700 border-slate-200 hover:bg-blue-50'">
                                <span x-show="ch.type === 'direct'" class="w-1.5 h-1.5 rounded-full"
                                      :class="ch.peer_online ? 'bg-emerald-400' : 'bg-slate-400'"></span>
                                <span x-text="ch.type === 'direct' ? ch.peer_name : ch.name"></span>
                                <span x-show="ch.unread_count > 0"
                                      class="px-1.5 rounded-full text-[9px] font-black bg-rose-500 text-white"
                                      x-text="ch.unread_count"></span>
                            </button>
                        </template>
                    </div>
                    <p x-show="drawerListTab === 'groups' && chatGroupChannels.filter(c => c.type === 'region_gc').length === 0" x-cloak
                       class="text-[10px] text-slate-500 px-1">
                        No regions loaded yet &mdash; Upload this contract's Excel file to auto-create regional <span class="font-mono"># [Region] GC</span> channels.
                    </p>
                </div>

                <!-- Messages Feed -->
                <div id="adminChatFeed" class="flex-1 p-4 overflow-y-auto space-y-3 bg-slate-50">
                    <template x-if="chatMessages.length === 0">
                        <p class="text-center text-xs text-slate-400 py-8"
                           x-text="drawerActiveChannel ? ('No messages yet in ' + (drawerActiveChannel.type === 'direct' ? drawerActiveChannel.peer_name : drawerActiveChannel.name) + '.') : 'Select a channel above.'"></p>
                    </template>
                    <template x-for="m in chatMessages" :key="m.id">
                        <div class="flex flex-col" :class="Number(m.sender_id) === Number(authUser?.id) ? 'items-end' : 'items-start'">
                            <div class="flex items-center gap-1.5 mb-0.5 px-1">
                                <span class="text-[10px] font-bold text-slate-600" x-text="m.sender_name"></span>
                                <span class="px-1.5 py-0.2 rounded text-[9px] font-black uppercase bg-indigo-100 text-indigo-800"
                                      x-text="m.role_badge || m.sender_role"></span>
                                <span class="text-[9px] text-slate-400 font-mono" x-text="formatChatTime(m.created_at)"></span>
                            </div>
                            <div class="max-w-[85%] px-3.5 py-2 rounded-2xl text-xs shadow-xs break-words"
                                 :class="Number(m.sender_id) === Number(authUser?.id)
                                     ? 'bg-royal-700 text-white rounded-br-sm'
                                     : 'bg-white border border-slate-200 text-slate-800 rounded-bl-sm'">
                                <p x-text="m.message"></p>
                            </div>
                        </div>
                    </template>
                </div>

                <!-- Reply Input Bar -->
                <form @submit.prevent="sendChatMessage" class="p-3 bg-white border-t border-slate-200 flex items-center gap-2">
                    <input type="text" x-model="newChatText" :disabled="!drawerActiveChannel"
                           :placeholder="drawerActiveChannel ? ('Message ' + (drawerActiveChannel.type === 'direct' ? drawerActiveChannel.peer_name : drawerActiveChannel.name) + '...') : 'Select a channel...'"
                           class="flex-1 px-3 py-2 text-xs bg-slate-100 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-royal-500 focus:bg-white">
                    <button type="submit" :disabled="!newChatText.trim() || !drawerActiveChannel"
                            class="px-3.5 py-2 bg-royal-700 hover:bg-royal-800 text-white rounded-xl text-xs font-bold flex items-center gap-1 disabled:opacity-40 transition">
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
                        <h3 class="text-sm font-bold">My Profile</h3>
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

    <!-- MODAL: + NEW PROJECT / CONTRACT WORKSPACE (With Immediate Excel Upload) -->
    <div x-show="newProjectModalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs">
        <div class="w-full max-w-xl bg-white rounded-2xl shadow-2xl border border-slate-200 overflow-hidden">
            <div class="px-6 py-4 bg-royal-sidebar text-white flex items-center justify-between">
                <div class="flex items-center gap-2.5">
                    <div class="p-2 rounded-lg bg-emerald-500/20 border border-emerald-400/30 text-emerald-300">
                        <i data-lucide="folder-plus" class="w-5 h-5"></i>
                    </div>
                    <div>
                        <h3 class="text-sm font-black">+ New Delivery Project / Contract</h3>
                        <p class="text-[11px] text-blue-200">Create a separate workspace with its own schools, regions, shipments &amp; Excel masterlist.</p>
                    </div>
                </div>
                <button @click="newProjectModalOpen = false" class="text-blue-200 hover:text-white text-xl leading-none">&times;</button>
            </div>

            <form @submit.prevent="submitNewProject()" class="p-6 space-y-4 text-xs">
                <div x-show="newProjectError" x-cloak class="p-2.5 bg-rose-50 border border-rose-200 text-rose-700 rounded-lg font-bold" x-text="newProjectError"></div>
                <div x-show="newProjectStatus" x-cloak class="p-2.5 bg-blue-50 border border-blue-200 text-royal-800 rounded-lg font-bold" x-text="newProjectStatus"></div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div class="sm:col-span-2">
                        <label class="block font-bold text-slate-700 mb-1">Project / Contract Name *</label>
                        <input type="text" x-model="newProjForm.name" required placeholder="e.g. DepEd Textbooks Batch 2 or MEXICO"
                               class="w-full px-3 py-2 border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-royal-500">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Short Code</label>
                        <input type="text" x-model="newProjForm.code" placeholder="Auto (e.g. TXB2)"
                               class="w-full px-3 py-2 border border-slate-300 rounded-lg font-mono uppercase focus:outline-none focus:ring-2 focus:ring-royal-500">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Contract No. *</label>
                        <input type="text" x-model="newProjForm.contract_no" required placeholder="e.g. 2026-DEPED-BLR-C205"
                               class="w-full px-3 py-2 border border-slate-300 rounded-lg font-mono focus:outline-none focus:ring-2 focus:ring-royal-500">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Client Name *</label>
                        <input type="text" x-model="newProjForm.client_name" required placeholder="Department of Education (DepEd)"
                               class="w-full px-3 py-2 border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-royal-500">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Cargo Type *</label>
                        <input type="text" x-model="newProjForm.cargo_type" required list="cargoTypePresets"
                               placeholder="e.g. Textbooks, Science & Math Kits, ICT..."
                               class="w-full px-3 py-2 border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-royal-500">
                        <datalist id="cargoTypePresets">
                            <option value="Science & Math Equipment"></option>
                            <option value="Textbooks & Learning Modules"></option>
                            <option value="ICT / Laptops & Smart TVs"></option>
                            <option value="School Furniture & Chairs"></option>
                            <option value="Regional Contract Cargo"></option>
                        </datalist>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Description (Optional)</label>
                        <input type="text" x-model="newProjForm.description" placeholder="Short notes about scope or lots..."
                               class="w-full px-3 py-2 border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-royal-500">
                    </div>
                </div>

                <!-- DepEd Quotation, Transaction & Target Completion Dates -->
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Quotation Date</label>
                        <input type="date" x-model="newProjForm.quotation_date"
                               class="w-full px-2.5 py-2 border border-slate-300 rounded-lg font-mono focus:outline-none focus:ring-2 focus:ring-royal-500">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Transaction Date</label>
                        <input type="date" x-model="newProjForm.transaction_date"
                               class="w-full px-2.5 py-2 border border-slate-300 rounded-lg font-mono focus:outline-none focus:ring-2 focus:ring-royal-500">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Target Completion Date</label>
                        <input type="date" x-model="newProjForm.target_completion_date"
                               class="w-full px-2.5 py-2 border border-slate-300 rounded-lg font-mono focus:outline-none focus:ring-2 focus:ring-royal-500">
                    </div>
                </div>

                <!-- Immediate Master Excel (.xlsx) Upload Zone -->
                <div class="p-4 rounded-xl bg-slate-50 border-2 border-dashed border-slate-300 hover:border-royal-400 transition">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <div class="font-black text-slate-800 flex items-center gap-1.5">
                                <i data-lucide="file-spreadsheet" class="w-4 h-4 text-emerald-600"></i>
                                <span>Master Excel (.xlsx) Upload (Optional — Upload Now or Later)</span>
                            </div>
                            <p class="text-[11px] text-slate-500 mt-0.5">
                                All regions, divisions, dynamic lots, and school statuses are detected automatically from every worksheet in your Excel file.
                            </p>
                        </div>
                        <label class="cursor-pointer px-3 py-1.5 bg-royal-600 hover:bg-royal-700 text-white rounded-lg font-bold flex-shrink-0 transition">
                            <span>Choose .xlsx</span>
                            <input type="file" accept=".xlsx,.xls" class="hidden" @change="newProjExcelFile = $event.target.files?.[0] || null">
                        </label>
                    </div>
                    <div x-show="newProjExcelFile" x-cloak class="mt-2.5 px-3 py-2 bg-emerald-50 border border-emerald-200 rounded-lg flex items-center justify-between text-emerald-900 font-bold">
                        <span class="truncate" x-text="'Selected: ' + (newProjExcelFile?.name || '')"></span>
                        <button type="button" @click="newProjExcelFile = null" class="text-rose-600 hover:underline ml-2">Remove</button>
                    </div>
                </div>

                <div class="pt-3 border-t flex items-center justify-end gap-2">
                    <button type="button" @click="newProjectModalOpen = false" :disabled="creatingProject"
                            class="px-4 py-2 bg-slate-100 hover:bg-slate-200 rounded-lg font-bold text-slate-700">Cancel</button>
                    <button type="submit" :disabled="creatingProject"
                            class="px-5 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg font-bold shadow-sm flex items-center gap-1.5 disabled:opacity-50">
                        <i data-lucide="check-circle-2" class="w-4 h-4"></i>
                        <span x-text="creatingProject ? 'Creating Workspace...' : (newProjExcelFile ? 'Create Project & Import Excel' : 'Create Project Workspace')"></span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function adminShell() {
            return {
                authUser: window.__GKE_USER__ || null,
                activeProject: window.__GKE_PROJECT__ || null,
                projects: window.__GKE_PROJECTS__ || [],
                projectMenuOpen: false,
                newProjectModalOpen: false,
                creatingProject: false,
                newProjectError: '',
                newProjectStatus: '',
                newProjExcelFile: null,
                newProjForm: {
                    name: '',
                    code: '',
                    contract_no: '',
                    client_name: 'Department of Education (DepEd)',
                    cargo_type: 'Educational Equipment',
                    description: '',
                    quotation_date: '',
                    transaction_date: '',
                    target_completion_date: ''
                },
                settingsOpen: false,
                notificationsOpen: false,
                messagesOpen: false,
                profileOpen: false,
                currentPath: window.location.pathname,
                globalSearch: '',
                chatOnlineUsers: [],
                chatGroupChannels: [],
                chatDirectChannels: [],
                chatPriorityMessages: [],
                chatPriorityUnread: 0,
                chatTotalUnread: 0,
                toasts: [],
                systemNotifications: [],
                drawerListTab: 'groups',
                drawerActiveChannel: null,
                chatMessages: [],
                newChatText: '',
                chatTimer: null,
                heartbeatTimer: null,
                can(permKey) {
                    if (!this.authUser) return true;
                    if (String(this.authUser.role || '').trim().toLowerCase() === 'super admin') return true;
                    return Boolean(this.authUser.permissions && this.authUser.permissions[permKey]);
                },
                canAny(keys) {
                    return Array.isArray(keys) && keys.some(k => this.can(k));
                },
                get chatOnlineCount() {
                    return this.chatOnlineUsers.filter(u => u.is_online).length;
                },
                get notificationBadgeCount() {
                    const unreadSys = this.systemNotifications.filter(n => !n.read).length;
                    return (this.can('view_messages') ? Number(this.chatPriorityUnread || 0) : 0) + unreadSys;
                },
                initShell() {
                    window.gkeNotify = (message, type = 'success', title = '') => {
                        this.pushToast(message, type, title);
                    };
                    window.addEventListener('gke:notify', (ev) => {
                        const d = ev.detail || {};
                        if (d.message) this.pushToast(d.message, d.type || 'info', d.title || '');
                    });
                    this.loadProjects();
                    this.sendChatHeartbeat();
                    this.heartbeatTimer = setInterval(() => this.sendChatHeartbeat(), 20000);
                    if (this.can('view_messages')) {
                        this.loadChatOverview();
                        this.chatTimer = setInterval(() => {
                            this.loadChatOverview();
                            if (this.messagesOpen && this.drawerActiveChannel) {
                                this.loadChatMessages(false);
                            }
                        }, 3000);
                    }
                    this.$nextTick(() => lucide.createIcons());
                },
                pushToast(message, type = 'success', title = '') {
                    const id = 't-' + Date.now() + '-' + Math.random().toString(36).slice(2, 6);
                    const defaultTitle = type === 'error' ? 'Notice' : (type === 'warning' ? 'Heads Up' : (type === 'info' ? 'Info' : 'Success'));
                    const item = {
                        id,
                        type,
                        title: title || defaultTitle,
                        message: String(message || ''),
                        created_at: new Date().toISOString(),
                        read: false
                    };
                    this.toasts.push(item);
                    if (this.toasts.length > 5) this.toasts.shift();
                    this.systemNotifications.unshift(item);
                    if (this.systemNotifications.length > 30) this.systemNotifications.pop();
                    setTimeout(() => this.dismissToast(id), type === 'error' ? 7000 : 4800);
                },
                dismissToast(id) {
                    this.toasts = this.toasts.filter(t => t.id !== id);
                },
                openNotifications() {
                    this.notificationsOpen = true;
                    if (this.can('view_messages')) this.loadChatOverview();
                    this.$nextTick(() => lucide.createIcons());
                },
                markAllSystemNotificationsRead() {
                    this.systemNotifications.forEach(n => { n.read = true; });
                },
                async openDrawerPriority(pm) {
                    if (pm.channel_id) {
                        const all = [...this.chatGroupChannels, ...this.chatDirectChannels];
                        const found = all.find(c => Number(c.id) === Number(pm.channel_id));
                        if (found) {
                            this.drawerListTab = found.type === 'direct' ? 'direct' : 'groups';
                            await this.selectDrawerChannel(found);
                            return;
                        }
                    }
                    if (pm.link) window.location.href = pm.link;
                },
                formatChatTime(iso) {
                    if (!iso) return '';
                    const d = new Date(iso);
                    return Number.isNaN(d.getTime()) ? String(iso).slice(11, 16) : d.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
                },
                async sendChatHeartbeat() {
                    try { await fetch('/api/chat/heartbeat', { method: 'POST' }); } catch (_) {}
                },
                async loadChatOverview() {
                    if (!this.can('view_messages')) return;
                    try {
                        const res = await fetch('/api/chat/channels');
                        if (!res.ok) return;
                        const data = await res.json();
                        this.chatOnlineUsers = data.online_users || [];
                        this.chatGroupChannels = data.group_channels || [];
                        this.chatDirectChannels = data.direct_channels || [];
                        this.chatPriorityMessages = data.priority_messages || [];
                        this.chatPriorityUnread = Number(data.priority_unread_count || 0);
                        this.chatTotalUnread = Number(data.total_unread || 0);
                        if (!this.drawerActiveChannel && this.chatGroupChannels.length > 0) {
                            this.drawerActiveChannel = this.chatGroupChannels[0];
                        }
                    } catch (_) {}
                },
                projectBadgeClass(code) {
                    const c = String(code || '').toUpperCase();
                    if (c.includes('MEXICO')) return 'bg-emerald-400/25 text-emerald-200 border border-emerald-400/40';
                    if (c.includes('TEXTBOOK') || c.includes('TXB')) return 'bg-amber-400/25 text-amber-200 border border-amber-400/40';
                    if (c.includes('SME')) return 'bg-sky-400/25 text-sky-200 border border-sky-400/40';
                    return 'bg-purple-400/25 text-purple-200 border border-purple-400/40';
                },
                async loadProjects() {
                    try {
                        const res = await fetch('/api/v1/projects');
                        if (res.ok) {
                            const data = await res.json();
                            this.projects = data.projects || this.projects;
                            this.activeProject = data.active_project || this.activeProject;
                            window.__GKE_PROJECT__ = this.activeProject;
                            window.__GKE_PROJECTS__ = this.projects;
                        }
                    } catch (_) {}
                },
                async switchProject(projectId) {
                    this.projectMenuOpen = false;
                    if (Number(projectId) === Number(this.activeProject?.id)) return;
                    const res = await fetch('/api/v1/projects/switch', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ project_id: Number(projectId) })
                    });
                    if (res.ok) {
                        window.location.reload();
                    }
                },
                openNewProjectModal() {
                    this.newProjForm = {
                        name: '',
                        code: '',
                        contract_no: '',
                        client_name: 'Department of Education (DepEd)',
                        cargo_type: 'Educational Equipment',
                        description: '',
                        quotation_date: '',
                        transaction_date: '',
                        target_completion_date: ''
                    };
                    this.newProjExcelFile = null;
                    this.newProjectError = '';
                    this.newProjectStatus = '';
                    this.newProjectModalOpen = true;
                    this.$nextTick(() => lucide.createIcons());
                },
                async submitNewProject() {
                    this.creatingProject = true;
                    this.newProjectError = '';
                    this.newProjectStatus = 'Creating contract workspace...';
                    try {
                        const res = await fetch('/api/v1/projects', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify({ ...this.newProjForm, activate: true })
                        });
                        const data = await res.json();
                        if (!res.ok) {
                            this.newProjectError = data.error || 'Failed to create project.';
                            this.newProjectStatus = '';
                            return;
                        }
                        const createdId = data.project?.id;
                        if (this.newProjExcelFile && createdId) {
                            this.newProjectStatus = `Importing ${this.newProjExcelFile.name} into ${data.project.name}...`;
                            const buf = await this.newProjExcelFile.arrayBuffer();
                            const upRes = await fetch('/api/v1/excel/import?project_id=' + encodeURIComponent(createdId), {
                                method: 'POST',
                                headers: { 'Content-Type': 'application/octet-stream', 'X-Filename': encodeURIComponent(this.newProjExcelFile.name) },
                                body: buf
                            });
                            const upData = await upRes.json();
                            if (!upRes.ok) {
                                this.newProjectError = 'Project created, but Excel import failed: ' + (upData.error || 'Unknown error');
                                this.newProjectStatus = '';
                                return;
                            }
                        }
                        this.newProjectModalOpen = false;
                        window.location.href = '/dashboard';
                    } catch (err) {
                        this.newProjectError = err.message || 'Network error while creating project.';
                        this.newProjectStatus = '';
                    } finally {
                        this.creatingProject = false;
                    }
                },
                async openMessages() {
                    this.messagesOpen = true;
                    await this.loadChatOverview();
                    if (!this.drawerActiveChannel && this.chatGroupChannels.length > 0) {
                        this.drawerActiveChannel = this.chatGroupChannels[0];
                    }
                    if (this.drawerActiveChannel) {
                        await this.loadChatMessages(true);
                    }
                    this.$nextTick(() => lucide.createIcons());
                },
                async selectDrawerChannel(ch) {
                    this.drawerActiveChannel = ch;
                    await this.loadChatMessages(true);
                    await this.loadChatOverview();
                },
                async startDrawerDm(peerUserId) {
                    const res = await fetch('/api/chat/direct', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ peer_user_id: Number(peerUserId) })
                    });
                    if (!res.ok) return;
                    const data = await res.json();
                    this.drawerListTab = 'direct';
                    await this.loadChatOverview();
                    const found = this.chatDirectChannels.find(c => Number(c.id) === Number(data.channel.id)) || data.channel;
                    await this.selectDrawerChannel(found);
                },
                async loadChatMessages(scrollBottom = false) {
                    if (!this.drawerActiveChannel) return;
                    try {
                        const res = await fetch(`/api/chat/channels/${this.drawerActiveChannel.id}/messages`);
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
                    if (!text || !this.drawerActiveChannel) return;
                    this.newChatText = '';
                    const res = await fetch(`/api/chat/channels/${this.drawerActiveChannel.id}/messages`, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ message: text })
                    });
                    if (res.ok) {
                        await this.loadChatMessages(true);
                        await this.loadChatOverview();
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

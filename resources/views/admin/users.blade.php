@extends('layouts.admin')

@section('title', 'Users & Database Administration')
@section('page_title', 'User Access Control & Cloud Database Manager')

@section('content')
<div class="space-y-6" x-data="adminUsersDbApp()" x-init="init()">

    <!-- Top Header & DB Connection Status Banner -->
    <div class="p-5 bg-gradient-to-r from-royal-950 via-royal-900 to-blue-800 text-white rounded-2xl shadow-lg flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div>
            <div class="flex items-center gap-2">
                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase tracking-wider bg-emerald-500/25 text-emerald-200 border border-emerald-400/40"
                      x-text="dbStatus.dialect ? dbStatus.dialect.toUpperCase() + ' ENGINE ACTIVE' : 'CONNECTING...'"></span>
                <span class="text-xs text-blue-200 font-mono" x-text="dbStatus.connectionInfo || ''"></span>
            </div>
            <h1 class="text-xl font-black mt-1.5">Role-Based User &amp; Database Administration</h1>
            <p class="text-xs text-blue-100/90 mt-0.5">
                Manage Super Admins, Region Coordinators, Warehouse Supervisors &amp; Field Drivers, or inspect/edit live database tables directly.
            </p>
        </div>

        <div class="flex items-center gap-2">
            <button @click="activeTab = 'users'"
                    class="px-4 py-2 rounded-xl text-xs font-bold transition flex items-center gap-1.5"
                    :class="activeTab === 'users' ? 'bg-white text-royal-900 shadow-md' : 'bg-white/10 text-white hover:bg-white/20'">
                <i data-lucide="shield-check" class="w-4 h-4"></i>
                <span>Users &amp; Roles (<span x-text="users.length"></span>)</span>
            </button>
            <button x-show="isSuperAdmin" @click="activeTab = 'database'; loadTable(selectedTable)"
                    class="px-4 py-2 rounded-xl text-xs font-bold transition flex items-center gap-1.5"
                    :class="activeTab === 'database' ? 'bg-white text-royal-900 shadow-md' : 'bg-white/10 text-white hover:bg-white/20'">
                <i data-lucide="database" class="w-4 h-4"></i>
                <span>Database Explorer</span>
            </button>
        </div>
    </div>

    <!-- Toast Notification -->
    <div x-show="toast" x-cloak x-transition
         class="p-3.5 rounded-xl bg-emerald-50 border border-emerald-300 text-emerald-900 text-xs font-bold flex items-center justify-between shadow-sm">
        <div class="flex items-center gap-2">
            <i data-lucide="check-circle-2" class="w-4 h-4 text-emerald-600"></i>
            <span x-text="toast"></span>
        </div>
        <button @click="toast = ''" class="text-emerald-600 hover:text-emerald-900">&times;</button>
    </div>

    <!-- ========================================================= -->
    <!-- TAB 1: USER & ROLE MANAGEMENT                             -->
    <!-- ========================================================= -->
    <div x-show="activeTab === 'users'" class="space-y-4">
        <div class="bg-white rounded-xl border border-slate-200/90 shadow-xs overflow-hidden">
            <div class="p-4 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div class="flex items-center gap-3 flex-1">
                    <div class="relative flex-1 max-w-sm">
                        <i data-lucide="search" class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2"></i>
                        <input type="text" x-model="userSearch" placeholder="Filter by name, email, role, or region..."
                               class="w-full pl-9 pr-3 py-1.5 text-xs bg-slate-50 border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-royal-500">
                    </div>
                    <select x-model="roleFilter" class="py-1.5 px-3 text-xs bg-slate-50 border border-slate-200 rounded-lg font-semibold text-slate-700">
                        <option value="">All Roles</option>
                        <option value="Super Admin">Super Admin</option>
                        <option value="Region Coordinator">Region Coordinator</option>
                        <option value="Warehouse Supervisor">Warehouse Supervisor</option>
                        <option value="Field Driver">Field Driver</option>
                    </select>
                </div>

                <button @click="openCreateUser()"
                        class="px-4 py-2 bg-royal-600 hover:bg-royal-700 text-white rounded-lg text-xs font-bold shadow-xs flex items-center gap-1.5 transition">
                    <i data-lucide="user-plus" class="w-4 h-4"></i>
                    <span>+ Create User</span>
                </button>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-xs text-left">
                    <thead class="bg-slate-50 text-slate-500 uppercase tracking-wider text-[10px] border-b border-slate-200">
                        <tr>
                            <th class="py-3 px-4">User / Email</th>
                            <th class="py-3 px-4">Role / Position &amp; Access</th>
                            <th class="py-3 px-4">Assigned Region</th>
                            <th class="py-3 px-4">Contact / Truck</th>
                            <th class="py-3 px-4">Status</th>
                            <th class="py-3 px-4 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <template x-for="u in filteredUsers" :key="u.id">
                            <tr class="hover:bg-slate-50/80 transition">
                                <td class="py-3 px-4">
                                    <div class="font-bold text-slate-900" x-text="u.name"></div>
                                    <div class="font-mono text-[11px] text-slate-500" x-text="u.email"></div>
                                </td>
                                <td class="py-3 px-4">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <span x-show="u.role_title"
                                              class="font-bold text-slate-900 text-xs"
                                              x-text="u.role_title"></span>
                                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold"
                                              :class="{
                                                  'bg-royal-100 text-royal-800': u.role === 'Super Admin',
                                                  'bg-indigo-100 text-indigo-800': u.role === 'Region Coordinator',
                                                  'bg-amber-100 text-amber-800': u.role === 'Warehouse Supervisor',
                                                  'bg-emerald-100 text-emerald-800': u.role === 'Field Driver'
                                              }"
                                              x-text="u.role"></span>
                                    </div>
                                    <div class="mt-1 flex items-center gap-1.5">
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10px] font-bold border"
                                              :class="permissionSummaryBadgeClass(u)"
                                              :title="permissionTooltip(u)"
                                              x-text="permissionSummaryLabel(u)"></span>
                                        <span x-show="u.has_custom_permissions && u.role !== 'Super Admin'"
                                              class="text-[9px] font-bold uppercase tracking-wider text-slate-400">Custom</span>
                                    </div>
                                </td>
                                <td class="py-3 px-4 font-semibold text-slate-700" x-text="u.assigned_region || 'All Regions'"></td>
                                <td class="py-3 px-4 text-slate-600">
                                    <div class="font-mono" x-text="u.phone || '—'"></div>
                                    <div x-show="u.truck_plate" class="text-[10px] text-blue-700 font-bold" x-text="u.truck_plate"></div>
                                </td>
                                <td class="py-3 px-4">
                                    <span class="px-2 py-0.5 rounded text-[10px] font-bold"
                                          :class="u.status === 'Inactive' ? 'bg-slate-200 text-slate-600' : 'bg-emerald-100 text-emerald-800'"
                                          x-text="u.status || 'Active'"></span>
                                </td>
                                <td class="py-3 px-4 text-right space-x-1 whitespace-nowrap">
                                    <button @click="openEditUser(u)" class="px-2.5 py-1 bg-slate-100 hover:bg-royal-100 hover:text-royal-800 text-slate-700 rounded font-bold transition">
                                        Edit
                                    </button>
                                    <button @click="openResetPassword(u)" class="px-2.5 py-1 bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-200 rounded font-bold transition">
                                        Reset PW
                                    </button>
                                    <button @click="deleteUser(u)" class="px-2 py-1 bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 rounded font-bold transition">
                                        Delete
                                    </button>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- ========================================================= -->
    <!-- TAB 2: IN-APP DATABASE EXPLORER & TABLE EDITOR            -->
    <!-- ========================================================= -->
    <div x-show="activeTab === 'database'" x-cloak class="grid grid-cols-1 lg:grid-cols-12 gap-5">
        <!-- Left Table List -->
        <div class="lg:col-span-3 space-y-3">
            <div class="bg-white rounded-xl border border-slate-200 shadow-xs p-4">
                <h3 class="text-xs font-black uppercase tracking-wider text-slate-500 mb-3">Database Tables</h3>
                <div class="space-y-1">
                    <template x-for="tbl in tables" :key="tbl.name">
                        <button @click="selectedTable = tbl.name; dbPage = 1; dbSearch = ''; loadTable(tbl.name)"
                                class="w-full flex items-center justify-between px-3 py-2 rounded-lg text-xs font-semibold transition"
                                :class="selectedTable === tbl.name ? 'bg-royal-600 text-white shadow-xs' : 'text-slate-700 hover:bg-slate-100'">
                            <span class="font-mono" x-text="tbl.name"></span>
                            <span class="px-1.5 py-0.5 rounded text-[10px] font-bold"
                                  :class="selectedTable === tbl.name ? 'bg-white/20 text-white' : 'bg-slate-100 text-slate-600'"
                                  x-text="tbl.count.toLocaleString()"></span>
                        </button>
                    </template>
                </div>

                <div class="mt-4 pt-4 border-t border-slate-100 text-[11px] text-slate-500 space-y-1">
                    <p class="font-bold text-slate-700">Cloud Deployment Ready</p>
                    <p>Set <code class="bg-slate-100 px-1 rounded text-royal-800">DATABASE_URL</code> for Render / Railway / Supabase / Aiven (PostgreSQL or MySQL). Automatically falls back to local SQLite when unset.</p>
                </div>
            </div>
        </div>

        <!-- Right Data Grid -->
        <div class="lg:col-span-9 bg-white rounded-xl border border-slate-200 shadow-xs overflow-hidden flex flex-col">
            <div class="p-4 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3 bg-slate-50">
                <div>
                    <h3 class="text-sm font-black text-slate-900 font-mono" x-text="'TABLE: ' + selectedTable"></h3>
                    <p class="text-[11px] text-slate-500">
                        Showing <strong x-text="tableRows.length"></strong> of <strong x-text="tableTotal.toLocaleString()"></strong> rows (Page <span x-text="dbPage"></span>)
                    </p>
                </div>
                <div class="flex items-center gap-2">
                    <input type="text" x-model="dbSearch" @keydown.enter="dbPage = 1; loadTable(selectedTable)"
                           placeholder="Search rows..."
                           class="px-3 py-1.5 text-xs bg-white border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-royal-500 w-44">
                    <button @click="dbPage = 1; loadTable(selectedTable)" class="px-3 py-1.5 bg-royal-600 text-white text-xs font-bold rounded-lg hover:bg-royal-700">
                        Search
                    </button>
                    <button @click="openEditRow(null)" class="px-3 py-1.5 bg-emerald-600 text-white text-xs font-bold rounded-lg hover:bg-emerald-700">
                        + Insert Row
                    </button>
                </div>
            </div>

            <div class="overflow-x-auto flex-1">
                <table class="w-full text-[11px] text-left">
                    <thead class="bg-slate-100 text-slate-600 font-mono uppercase text-[10px] border-b border-slate-200">
                        <tr>
                            <th class="py-2.5 px-3 sticky left-0 bg-slate-100 z-10">Actions</th>
                            <template x-for="col in visibleCols" :key="col.name">
                                <th class="py-2.5 px-3 whitespace-nowrap" x-text="col.name"></th>
                            </template>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <template x-for="row in tableRows" :key="row.id">
                            <tr class="hover:bg-blue-50/40 transition">
                                <td class="py-2 px-3 whitespace-nowrap sticky left-0 bg-white border-r border-slate-100 space-x-1">
                                    <button @click="openEditRow(row)" class="px-2 py-0.5 bg-royal-50 text-royal-700 hover:bg-royal-100 rounded font-bold">Edit</button>
                                    <button @click="deleteTableRow(row)" class="px-2 py-0.5 bg-rose-50 text-rose-700 hover:bg-rose-100 rounded font-bold">Del</button>
                                </td>
                                <template x-for="col in visibleCols" :key="col.name">
                                    <td class="py-2 px-3 max-w-[200px] truncate font-mono text-slate-700"
                                        :title="formatDbCell(col.name, row[col.name])"
                                        x-text="formatDbCell(col.name, row[col.name])"></td>
                                </template>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>

            <!-- Pagination Footer -->
            <div class="p-3 bg-slate-50 border-t border-slate-200 flex items-center justify-between text-xs">
                <button @click="if (dbPage > 1) { dbPage--; loadTable(selectedTable); }" :disabled="dbPage <= 1"
                        class="px-3 py-1 bg-white border border-slate-300 rounded font-bold text-slate-700 disabled:opacity-40">
                    &larr; Previous
                </button>
                <span class="font-semibold text-slate-600">Page <span x-text="dbPage"></span> of <span x-text="Math.max(1, Math.ceil(tableTotal / 25))"></span></span>
                <button @click="if (dbPage * 25 < tableTotal) { dbPage++; loadTable(selectedTable); }" :disabled="dbPage * 25 >= tableTotal"
                        class="px-3 py-1 bg-white border border-slate-300 rounded font-bold text-slate-700 disabled:opacity-40">
                    Next &rarr;
                </button>
            </div>
        </div>
    </div>

    <!-- ========================================================= -->
    <!-- MODAL: CREATE / EDIT USER                                 -->
    <!-- ========================================================= -->
    <div x-show="userModalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 backdrop-blur-xs">
        <div class="w-full max-w-2xl bg-white rounded-2xl shadow-2xl border border-slate-200 overflow-hidden max-h-[92vh] flex flex-col">
            <div class="px-6 py-4 bg-royal-sidebar text-white flex items-center justify-between flex-shrink-0">
                <div>
                    <h3 class="text-sm font-bold" x-text="editingUser.id ? 'Edit User Account & Permissions' : 'Create New User Account'"></h3>
                    <p class="text-[11px] text-blue-200/90 mt-0.5">Assign a custom position title and granular module permissions.</p>
                </div>
                <button @click="userModalOpen = false" class="text-blue-200 hover:text-white text-xl leading-none">&times;</button>
            </div>
            <form @submit.prevent="saveUser" class="p-6 space-y-4 text-xs overflow-y-auto flex-1">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-slate-600 mb-1">Full Name</label>
                        <input type="text" x-model="editingUser.name" required class="w-full px-3 py-2 border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-royal-500">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-600 mb-1">Email Address</label>
                        <input type="email" x-model="editingUser.email" required class="w-full px-3 py-2 border border-slate-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-royal-500">
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-slate-600 mb-1">Base Account Role (Routing)</label>
                        <select x-model="editingUser.role" @change="onBaseRoleChange()" class="w-full px-3 py-2 border border-slate-300 rounded-lg font-semibold focus:outline-none focus:ring-2 focus:ring-royal-500">
                            <option x-show="isSuperAdmin" value="Super Admin">Super Admin</option>
                            <option value="Region Coordinator">Region Coordinator</option>
                            <option value="Warehouse Supervisor">Warehouse Supervisor</option>
                            <option value="Field Driver">Field Driver</option>
                        </select>
                        <p class="text-[10px] text-slate-400 mt-1">Field Driver routes to Mobile PWA; other roles route to Admin Portal.</p>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-600 mb-1">Role / Position Title</label>
                        <input type="text"
                               list="roleTitleSuggestions"
                               x-model="editingUser.role_title"
                               placeholder="e.g. Operations Manager, Billing Officer, POD Auditor..."
                               class="w-full px-3 py-2 border border-slate-300 rounded-lg font-semibold focus:outline-none focus:ring-2 focus:ring-royal-500">
                        <datalist id="roleTitleSuggestions">
                            <option value="Operations Manager"></option>
                            <option value="Dispatcher"></option>
                            <option value="Billing Officer"></option>
                            <option value="Warehouse Staff"></option>
                            <option value="POD Auditor"></option>
                            <option value="Field Driver"></option>
                            <option value="Region Coordinator"></option>
                            <option value="Fleet Manager"></option>
                        </datalist>
                        <p class="text-[10px] text-slate-400 mt-1">Free-text title shown on profile, users table &amp; operations chat.</p>
                    </div>
                </div>

                <!-- Dynamic Per-User Permissions Section -->
                <div class="p-4 rounded-xl bg-slate-50 border border-slate-200 space-y-3">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                        <div>
                            <h4 class="text-xs font-black text-slate-800 flex items-center gap-1.5">
                                <i data-lucide="shield-check" class="w-4 h-4 text-royal-600"></i>
                                <span>Allowed Features (Check to Grant Access)</span>
                            </h4>
                            <p class="text-[10px] text-slate-500 mt-0.5">Use a quick preset or toggle individual modules freely.</p>
                        </div>
                        <span class="px-2.5 py-1 rounded-full text-[10px] font-black self-start sm:self-auto"
                              :class="editingUser.role === 'Super Admin' ? 'bg-royal-100 text-royal-800 border border-royal-200' : 'bg-white text-slate-700 border border-slate-300'"
                              x-text="selectedPermissionsCount + '/' + permissionDefs.length + ' Permissions'"></span>
                    </div>

                    <!-- Quick-Fill Preset Buttons -->
                    <div class="flex flex-wrap items-center gap-1.5">
                        <button type="button" @click="applyPermissionPreset('admin')"
                                class="px-2.5 py-1 rounded-lg bg-royal-50 hover:bg-royal-100 text-royal-800 border border-royal-200 text-[11px] font-bold transition">
                            Preset: Admin
                        </button>
                        <button type="button" @click="applyPermissionPreset('coordinator')"
                                class="px-2.5 py-1 rounded-lg bg-indigo-50 hover:bg-indigo-100 text-indigo-800 border border-indigo-200 text-[11px] font-bold transition">
                            Preset: Coordinator
                        </button>
                        <button type="button" @click="applyPermissionPreset('billing')"
                                class="px-2.5 py-1 rounded-lg bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-200 text-[11px] font-bold transition">
                            Preset: Billing/Audit Only
                        </button>
                        <button type="button" @click="applyPermissionPreset('driver')"
                                class="px-2.5 py-1 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border border-emerald-200 text-[11px] font-bold transition">
                            Preset: Driver
                        </button>
                    </div>

                    <div x-show="editingUser.role === 'Super Admin'" x-cloak
                         class="px-3 py-2 rounded-lg bg-royal-50 border border-royal-200 text-royal-800 text-[11px] font-semibold">
                        Super Admin accounts always retain full 8/8 access across all views and APIs.
                    </div>

                    <!-- Permission Checkboxes Grid -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                        <template x-for="perm in permissionDefs" :key="perm.key">
                            <label class="flex items-start gap-2.5 p-2.5 rounded-lg border transition cursor-pointer select-none"
                                   :class="isPermChecked(perm.key) ? 'bg-white border-royal-300 shadow-2xs' : 'bg-slate-100/60 border-slate-200 hover:bg-white'">
                                <input type="checkbox"
                                       :checked="isPermChecked(perm.key)"
                                       :disabled="editingUser.role === 'Super Admin'"
                                       @change="togglePermission(perm.key, $event.target.checked)"
                                       class="mt-0.5 w-4 h-4 rounded text-royal-600 border-slate-300 focus:ring-royal-500 disabled:opacity-60">
                                <div class="min-w-0 leading-tight">
                                    <div class="font-bold text-slate-800 text-[11px]" x-text="perm.label"></div>
                                    <div class="font-mono text-[9px] text-slate-400 mt-0.5" x-text="perm.key"></div>
                                </div>
                            </label>
                        </template>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div class="relative" @click.away="regionDropdownOpen = false">
                        <label class="block font-bold text-slate-600 mb-1">Assigned Region</label>
                        <div class="relative flex items-center">
                            <input type="text"
                                   list="userDynamicRegionsList"
                                   x-model="editingUser.assigned_region"
                                   @focus="regionDropdownOpen = true"
                                   @input="regionDropdownOpen = true"
                                   autocomplete="off"
                                   placeholder="Type any region (e.g. Region XI, NCR) or All Regions..."
                                   class="w-full pl-3 pr-14 py-2 border border-slate-300 rounded-lg font-semibold focus:outline-none focus:ring-2 focus:ring-royal-500">
                            <button type="button"
                                    x-show="editingUser.assigned_region"
                                    @click="editingUser.assigned_region = ''; regionDropdownOpen = true"
                                    title="Clear region to type or pick another"
                                    class="absolute right-7 text-slate-400 hover:text-slate-700 px-1 text-sm leading-none font-bold">&times;</button>
                            <button type="button"
                                    @click="regionDropdownOpen = !regionDropdownOpen"
                                    title="Show region suggestions"
                                    class="absolute right-1.5 text-slate-400 hover:text-royal-700 p-1">
                                <span class="text-[10px] leading-none">▾</span>
                            </button>
                        </div>

                        <!-- Always-accessible Region Suggestion Popover (shows ALL regions even when 'All Regions' is filled) -->
                        <div x-show="regionDropdownOpen" x-cloak
                             class="absolute left-0 right-0 top-full mt-1 z-30 bg-white border border-slate-200 rounded-xl shadow-xl max-h-48 overflow-y-auto py-1 text-xs">
                            <button type="button" @click="selectUserRegion('All Regions')"
                                    class="w-full px-3 py-1.5 text-left hover:bg-royal-50 flex items-center justify-between font-bold text-slate-800"
                                    :class="editingUser.assigned_region === 'All Regions' ? 'bg-royal-50 text-royal-800' : ''">
                                <span>All Regions</span>
                                <span class="text-[9px] text-slate-400 uppercase">Nationwide</span>
                            </button>

                            <template x-if="selectedProjectRegions.length > 0">
                                <div>
                                    <div class="px-3 pt-1.5 pb-0.5 text-[9px] font-black uppercase tracking-wider text-royal-600 border-t border-slate-100">
                                        Selected Contract Regions (<span x-text="selectedProjectRegions.length"></span>)
                                    </div>
                                    <template x-for="reg in filteredSelectedProjectRegions" :key="'proj-' + reg">
                                        <button type="button" @click="selectUserRegion(reg)"
                                                class="w-full px-3 py-1.5 text-left hover:bg-royal-50 font-semibold text-slate-700 flex items-center justify-between"
                                                :class="editingUser.assigned_region === reg ? 'bg-royal-50 text-royal-800 font-bold' : ''">
                                            <span x-text="reg"></span>
                                            <span x-show="editingUser.assigned_region === reg" class="text-royal-600 font-black">✓</span>
                                        </button>
                                    </template>
                                </div>
                            </template>

                            <template x-if="filteredOtherProjectRegions.length > 0">
                                <div>
                                    <div class="px-3 pt-1.5 pb-0.5 text-[9px] font-black uppercase tracking-wider text-slate-400 border-t border-slate-100">
                                        Other Regions Across Projects
                                    </div>
                                    <template x-for="reg in filteredOtherProjectRegions" :key="'other-' + reg">
                                        <button type="button" @click="selectUserRegion(reg)"
                                                class="w-full px-3 py-1.5 text-left hover:bg-royal-50 font-semibold text-slate-600 flex items-center justify-between"
                                                :class="editingUser.assigned_region === reg ? 'bg-royal-50 text-royal-800 font-bold' : ''">
                                            <span x-text="reg"></span>
                                            <span x-show="editingUser.assigned_region === reg" class="text-royal-600 font-black">✓</span>
                                        </button>
                                    </template>
                                </div>
                            </template>

                            <div class="px-3 py-1.5 border-t border-slate-100 text-[10px] text-slate-400 bg-slate-50">
                                Type any custom region name directly in the box above.
                            </div>
                        </div>

                        <datalist id="userDynamicRegionsList">
                            <option value="All Regions"></option>
                            <template x-for="reg in combinedRegionSuggestions" :key="'dl-' + reg">
                                <option :value="reg"></option>
                            </template>
                        </datalist>
                        <p class="text-[10px] text-slate-400 mt-1"
                           x-text="combinedRegionSuggestions.length > 0 ? ('Pick from ' + combinedRegionSuggestions.length + ' region(s) or type any custom region freely.') : 'Type any custom region (e.g. Region XI, NCR, Sample Region) or All Regions.'"></p>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-600 mb-1">Status</label>
                        <select x-model="editingUser.status" class="w-full px-3 py-2 border border-slate-300 rounded-lg font-semibold">
                            <option value="Active">Active</option>
                            <option value="On-Trip">On-Trip</option>
                            <option value="Inactive">Inactive</option>
                        </select>
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-slate-600 mb-1">Default Project / Contract</label>
                        <select x-model.number="editingUser.project_id" @change="loadRegionsForProject(editingUser.project_id)"
                                class="w-full px-3 py-2 border border-slate-300 rounded-lg font-semibold">
                            <template x-for="p in projects" :key="p.id">
                                <option :value="Number(p.id)" x-text="p.code + ' — ' + p.name"></option>
                            </template>
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-600 mb-1">Multi-Project Access</label>
                        <select x-model="editingUser.allowed_projects" class="w-full px-3 py-2 border border-slate-300 rounded-lg font-semibold">
                            <option value="ALL">All Projects (Multi-Contract Access)</option>
                            <template x-for="p in projects" :key="'allow-' + p.id">
                                <option :value="String(p.id)" x-text="'Only ' + p.code + ' (' + p.name + ')'"></option>
                            </template>
                        </select>
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block font-bold text-slate-600 mb-1">Phone</label>
                        <input type="text" x-model="editingUser.phone" placeholder="09XXXXXXXXX" class="w-full px-3 py-2 border border-slate-300 rounded-lg">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-600 mb-1">Truck Plate</label>
                        <input type="text" x-model="editingUser.truck_plate" placeholder="LAU 3764" class="w-full px-3 py-2 border border-slate-300 rounded-lg">
                    </div>
                </div>
                <div x-show="!editingUser.id">
                    <label class="block font-bold text-slate-600 mb-1">Initial Password</label>
                    <input type="password" x-model="editingUser.password" :required="!editingUser.id" placeholder="Min 6 characters" class="w-full px-3 py-2 border border-slate-300 rounded-lg">
                </div>

                <div class="pt-3 border-t flex justify-end gap-2">
                    <button type="button" @click="userModalOpen = false" class="px-4 py-2 bg-slate-100 rounded-lg font-bold text-slate-700">Cancel</button>
                    <button type="submit" class="px-5 py-2 bg-royal-600 hover:bg-royal-700 text-white rounded-lg font-bold">Save User</button>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL: RESET PASSWORD -->
    <div x-show="pwModalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 backdrop-blur-xs">
        <div class="w-full max-w-sm bg-white rounded-2xl shadow-2xl border border-slate-200 overflow-hidden">
            <div class="px-5 py-3.5 bg-amber-600 text-white flex items-center justify-between">
                <h3 class="text-sm font-bold">Reset User Password</h3>
                <button @click="pwModalOpen = false" class="text-amber-100 hover:text-white">&times;</button>
            </div>
            <form @submit.prevent="submitResetPassword" class="p-5 space-y-4 text-xs">
                <p class="text-slate-600">Set a new password for <strong class="text-slate-900" x-text="pwTarget.email"></strong>:</p>
                <input type="password" x-model="newPassword" required minlength="6" placeholder="New password (min 6 chars)"
                       class="w-full px-3 py-2 border border-slate-300 rounded-lg">
                <div class="flex justify-end gap-2">
                    <button type="button" @click="pwModalOpen = false" class="px-3 py-2 bg-slate-100 rounded-lg font-bold text-slate-700">Cancel</button>
                    <button type="submit" class="px-4 py-2 bg-amber-600 hover:bg-amber-700 text-white rounded-lg font-bold">Update Password</button>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL: EDIT / INSERT DATABASE ROW -->
    <div x-show="rowModalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 backdrop-blur-xs">
        <div class="w-full max-w-2xl bg-white rounded-2xl shadow-2xl border border-slate-200 overflow-hidden max-h-[85vh] flex flex-col">
            <div class="px-6 py-4 bg-royal-sidebar text-white flex items-center justify-between">
                <h3 class="text-sm font-bold font-mono" x-text="(editingRowId ? 'EDIT ROW #' + editingRowId : 'INSERT ROW') + ' — ' + selectedTable"></h3>
                <button @click="rowModalOpen = false" class="text-blue-200 hover:text-white">&times;</button>
            </div>
            <form @submit.prevent="saveTableRow" class="p-6 overflow-y-auto flex-1 space-y-3 text-xs">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <template x-for="col in editableCols" :key="col.name">
                        <div>
                            <label class="block font-mono font-bold text-slate-600 mb-1" x-text="col.name"></label>
                            <input type="text" x-model="editingRowData[col.name]"
                                   class="w-full px-2.5 py-1.5 border border-slate-300 rounded-lg font-mono text-xs">
                        </div>
                    </template>
                </div>
                <div class="pt-4 border-t flex justify-end gap-2">
                    <button type="button" @click="rowModalOpen = false" class="px-4 py-2 bg-slate-100 rounded-lg font-bold text-slate-700">Cancel</button>
                    <button type="submit" class="px-5 py-2 bg-royal-600 hover:bg-royal-700 text-white rounded-lg font-bold">Commit to Database</button>
                </div>
            </form>
        </div>
    </div>

</div>

<script>
function adminUsersDbApp() {
    const DEFAULT_PERMISSION_DEFS = [
        { key: 'view_dashboard', label: 'View Dashboard & Analytics' },
        { key: 'manage_routes', label: 'Plan Routes & Assign Schools' },
        { key: 'manage_shipments', label: 'Manage Shipments' },
        { key: 'manage_vehicles', label: 'Manage Fleet Vehicles' },
        { key: 'view_pod_audit', label: 'View POD Audit & Photo Archive' },
        { key: 'export_reports', label: 'Download PDF Collages & ZIP Backups' },
        { key: 'view_messages', label: 'Access Messages & Priority Alerts' },
        { key: 'manage_users', label: 'Create/Edit Users & Roles' }
    ];

    return {
        isSuperAdmin: String(window.__GKE_USER__?.role || '').trim().toLowerCase() === 'super admin',
        permissionDefs: DEFAULT_PERMISSION_DEFS,
        activeTab: 'users',
        toast: '',
        dbStatus: {},
        users: [],
        projects: window.__GKE_PROJECTS__ || [],
        regions: [],
        selectedProjectRegions: [],
        allProjectRegions: [],
        regionDropdownOpen: false,
        userSearch: '',
        roleFilter: '',
        userModalOpen: false,
        editingUser: {},
        pwModalOpen: false,
        pwTarget: {},
        newPassword: '',

        // DB Explorer state
        tables: [],
        selectedTable: 'schools',
        tableColumns: [],
        tableRows: [],
        tableTotal: 0,
        dbPage: 1,
        dbSearch: '',
        rowModalOpen: false,
        editingRowId: null,
        editingRowData: {},

        get filteredUsers() {
            const q = this.userSearch.toLowerCase().trim();
            return this.users.filter(u => {
                if (this.roleFilter && u.role !== this.roleFilter) return false;
                if (!q) return true;
                return (u.name || '').toLowerCase().includes(q)
                    || (u.email || '').toLowerCase().includes(q)
                    || (u.role || '').toLowerCase().includes(q)
                    || (u.role_title || '').toLowerCase().includes(q)
                    || (u.assigned_region || '').toLowerCase().includes(q);
            });
        },
        get selectedPermissionsCount() {
            if (this.editingUser?.role === 'Super Admin') return this.permissionDefs.length;
            const perms = this.editingUser?.permissions || {};
            return this.permissionDefs.reduce((acc, p) => acc + (perms[p.key] ? 1 : 0), 0);
        },
        get visibleCols() {
            return this.tableColumns.slice(0, 12);
        },
        get editableCols() {
            return this.tableColumns.filter(c => !c.pk && c.name !== 'password_hash');
        },
        get combinedRegionSuggestions() {
            const set = new Set([...(this.selectedProjectRegions || []), ...(this.allProjectRegions || []), ...(this.regions || [])]);
            set.delete('All Regions');
            return [...set].filter(Boolean);
        },
        get filteredSelectedProjectRegions() {
            const raw = String(this.editingUser.assigned_region || '').trim();
            const q = raw.toLowerCase();
            if (!q || q === 'all regions' || this.combinedRegionSuggestions.some(r => r.toLowerCase() === q)) {
                return this.selectedProjectRegions;
            }
            return this.selectedProjectRegions.filter(r => r.toLowerCase().includes(q));
        },
        get filteredOtherProjectRegions() {
            const projSet = new Set(this.selectedProjectRegions || []);
            const others = (this.allProjectRegions || []).filter(r => r && r !== 'All Regions' && !projSet.has(r));
            const raw = String(this.editingUser.assigned_region || '').trim();
            const q = raw.toLowerCase();
            if (!q || q === 'all regions' || this.combinedRegionSuggestions.some(r => r.toLowerCase() === q)) {
                return others;
            }
            return others.filter(r => r.toLowerCase().includes(q));
        },

        async init() {
            const tasks = [this.loadUsers(), this.loadRegionsAndProjects()];
            if (this.isSuperAdmin) tasks.push(this.loadDbMeta());
            await Promise.all(tasks);
            this.$nextTick(() => lucide.createIcons());
        },
        defaultPermissionsForRole(role) {
            const low = String(role || '').trim().toLowerCase();
            if (low === 'super admin') {
                return Object.fromEntries(this.permissionDefs.map(p => [p.key, true]));
            }
            if (low === 'field driver' || low === 'driver') {
                return {
                    view_dashboard: false,
                    manage_routes: false,
                    manage_shipments: false,
                    manage_vehicles: false,
                    view_pod_audit: false,
                    export_reports: false,
                    view_messages: true,
                    manage_users: false
                };
            }
            return {
                view_dashboard: true,
                manage_routes: true,
                manage_shipments: true,
                manage_vehicles: true,
                view_pod_audit: true,
                export_reports: true,
                view_messages: true,
                manage_users: false
            };
        },
        normalizePermsObj(raw, role) {
            const defaults = this.defaultPermissionsForRole(role);
            if (String(role || '').trim().toLowerCase() === 'super admin') {
                return Object.fromEntries(this.permissionDefs.map(p => [p.key, true]));
            }
            if (!raw || typeof raw !== 'object') return defaults;
            const out = {};
            for (const p of this.permissionDefs) {
                out[p.key] = Boolean(raw[p.key]);
            }
            return out;
        },
        isPermChecked(key) {
            if (this.editingUser?.role === 'Super Admin') return true;
            return Boolean(this.editingUser?.permissions && this.editingUser.permissions[key]);
        },
        togglePermission(key, checked) {
            if (this.editingUser?.role === 'Super Admin') return;
            if (!this.editingUser.permissions || typeof this.editingUser.permissions !== 'object') {
                this.editingUser.permissions = this.defaultPermissionsForRole(this.editingUser.role);
            }
            this.editingUser.permissions = {
                ...this.editingUser.permissions,
                [key]: Boolean(checked)
            };
        },
        onBaseRoleChange() {
            if (this.editingUser.role === 'Super Admin') {
                this.editingUser.permissions = Object.fromEntries(this.permissionDefs.map(p => [p.key, true]));
            } else if (!this.editingUser.id) {
                this.editingUser.permissions = this.defaultPermissionsForRole(this.editingUser.role);
            }
        },
        applyPermissionPreset(preset) {
            if (preset === 'admin') {
                if (this.editingUser.role === 'Field Driver') this.editingUser.role = 'Region Coordinator';
                this.editingUser.permissions = Object.fromEntries(this.permissionDefs.map(p => [p.key, true]));
                if (!String(this.editingUser.role_title || '').trim()) this.editingUser.role_title = 'Operations Manager';
            } else if (preset === 'coordinator') {
                if (this.editingUser.role === 'Super Admin' || this.editingUser.role === 'Field Driver') {
                    this.editingUser.role = 'Region Coordinator';
                }
                this.editingUser.permissions = {
                    view_dashboard: true,
                    manage_routes: true,
                    manage_shipments: true,
                    manage_vehicles: true,
                    view_pod_audit: true,
                    export_reports: true,
                    view_messages: true,
                    manage_users: false
                };
                if (!String(this.editingUser.role_title || '').trim()) this.editingUser.role_title = 'Dispatcher';
            } else if (preset === 'billing') {
                if (this.editingUser.role === 'Super Admin' || this.editingUser.role === 'Field Driver') {
                    this.editingUser.role = 'Region Coordinator';
                }
                this.editingUser.permissions = {
                    view_dashboard: false,
                    manage_routes: false,
                    manage_shipments: false,
                    manage_vehicles: false,
                    view_pod_audit: true,
                    export_reports: true,
                    view_messages: false,
                    manage_users: false
                };
                if (!String(this.editingUser.role_title || '').trim()) this.editingUser.role_title = 'Billing Officer';
            } else if (preset === 'driver') {
                this.editingUser.role = 'Field Driver';
                this.editingUser.permissions = {
                    view_dashboard: false,
                    manage_routes: false,
                    manage_shipments: false,
                    manage_vehicles: false,
                    view_pod_audit: false,
                    export_reports: false,
                    view_messages: true,
                    manage_users: false
                };
                if (!String(this.editingUser.role_title || '').trim()) this.editingUser.role_title = 'Field Driver';
            }
        },
        permissionSummaryLabel(u) {
            const total = Number(u.permissions_total_count || this.permissionDefs.length);
            const granted = u.role === 'Super Admin'
                ? total
                : Number(u.permissions_granted_count ?? this.permissionDefs.reduce((acc, p) => acc + (u.permissions?.[p.key] ? 1 : 0), 0));
            return `${granted}/${total} Permissions`;
        },
        permissionSummaryBadgeClass(u) {
            const total = Number(u.permissions_total_count || this.permissionDefs.length);
            const granted = u.role === 'Super Admin'
                ? total
                : Number(u.permissions_granted_count ?? 0);
            if (granted >= total) return 'bg-royal-50 text-royal-800 border-royal-200';
            if (granted >= 5) return 'bg-emerald-50 text-emerald-800 border-emerald-200';
            if (granted >= 1) return 'bg-amber-50 text-amber-800 border-amber-200';
            return 'bg-slate-100 text-slate-600 border-slate-200';
        },
        permissionTooltip(u) {
            if (u.role === 'Super Admin') return 'Full Access: ' + this.permissionDefs.map(p => p.label).join(', ');
            const granted = this.permissionDefs.filter(p => u.permissions?.[p.key]).map(p => p.label);
            return granted.length > 0 ? ('Allowed: ' + granted.join(' • ')) : 'No admin modules checked';
        },
        formatDbCell(colName, val) {
            if (colName === 'password_hash') return '••••••••';
            if (val === null || val === undefined) return '';
            if (typeof val === 'object') return JSON.stringify(val);
            return String(val);
        },
        async loadRegionsAndProjects() {
            const [rRes, pRes] = await Promise.all([fetch('/api/v1/regions'), fetch('/api/v1/projects')]);
            if (pRes.ok) this.projects = (await pRes.json()).projects || this.projects;
            if (rRes.ok) {
                const rData = await rRes.json();
                this.regions = rData.regions || [];
                this.selectedProjectRegions = [...this.regions];
                this.allProjectRegions = rData.all_project_regions || [...this.regions];
            }
            this.mergeRegionsFromProjectsCache();
        },
        mergeRegionsFromProjectsCache() {
            const merged = new Set(this.allProjectRegions || []);
            for (const p of (this.projects || [])) {
                const list = Array.isArray(p.regions_json) ? p.regions_json : [];
                for (const r of list) if (r) merged.add(r);
            }
            this.allProjectRegions = [...merged].sort((a, b) => a.localeCompare(b, undefined, { numeric: true, sensitivity: 'base' }));
        },
        async loadRegionsForProject(projectId) {
            const pid = Number(projectId || window.__GKE_PROJECT__?.id || 1);
            const proj = (this.projects || []).find(p => Number(p.id) === pid);
            if (proj && Array.isArray(proj.regions_json)) {
                this.selectedProjectRegions = [...proj.regions_json];
            }
            try {
                const res = await fetch('/api/v1/regions?project_id=' + encodeURIComponent(pid));
                if (res.ok) {
                    const data = await res.json();
                    this.selectedProjectRegions = data.regions || [];
                    if (Array.isArray(data.all_project_regions)) {
                        this.allProjectRegions = data.all_project_regions;
                        this.mergeRegionsFromProjectsCache();
                    }
                }
            } catch (_) {}
        },
        selectUserRegion(reg) {
            this.editingUser.assigned_region = reg;
            this.regionDropdownOpen = false;
        },
        notify(msg) {
            this.toast = msg;
            setTimeout(() => { if (this.toast === msg) this.toast = ''; }, 4500);
        },
        async loadUsers() {
            const res = await fetch('/api/v1/admin/users');
            if (res.ok) {
                const data = await res.json();
                this.users = data.users || [];
                if (Array.isArray(data.permission_definitions) && data.permission_definitions.length > 0) {
                    this.permissionDefs = data.permission_definitions;
                }
            }
        },
        async loadDbMeta() {
            if (!this.isSuperAdmin) return;
            const res = await fetch('/api/v1/admin/db/tables');
            if (res.ok) {
                const data = await res.json();
                this.dbStatus = { dialect: data.dialect, connectionInfo: data.connectionInfo };
                this.tables = data.tables || [];
            }
        },
        async loadTable(tbl) {
            const params = new URLSearchParams({ page: this.dbPage, limit: 25, search: this.dbSearch });
            const res = await fetch(`/api/v1/admin/db/table/${encodeURIComponent(tbl)}?${params}`);
            if (res.ok) {
                const data = await res.json();
                this.tableColumns = data.columns || [];
                this.tableRows = data.rows || [];
                this.tableTotal = data.total || 0;
            }
        },
        openCreateUser() {
            const defaultProjId = Number(window.__GKE_PROJECT__?.id || this.projects[0]?.id || 1);
            this.editingUser = {
                name: '',
                email: '',
                password: '',
                role: 'Region Coordinator',
                role_title: '',
                permissions: this.defaultPermissionsForRole('Region Coordinator'),
                project_id: defaultProjId,
                allowed_projects: 'ALL',
                assigned_region: 'All Regions',
                phone: '',
                truck_plate: '',
                status: 'Active'
            };
            this.regionDropdownOpen = false;
            this.userModalOpen = true;
            this.loadRegionsForProject(defaultProjId);
            this.$nextTick(() => lucide.createIcons());
        },
        openEditUser(u) {
            const projId = Number(u.project_id || window.__GKE_PROJECT__?.id || 1);
            this.editingUser = {
                ...u,
                role_title: u.role_title || '',
                permissions: this.normalizePermsObj(u.permissions, u.role),
                project_id: projId,
                assigned_region: u.assigned_region ?? 'All Regions'
            };
            this.regionDropdownOpen = false;
            this.userModalOpen = true;
            this.loadRegionsForProject(projId);
            this.$nextTick(() => lucide.createIcons());
        },
        async saveUser() {
            const isEdit = Boolean(this.editingUser.id);
            const url = isEdit ? `/api/v1/admin/users/${this.editingUser.id}` : '/api/v1/admin/users';
            const payload = {
                ...this.editingUser,
                role_title: String(this.editingUser.role_title || '').trim(),
                permissions: this.normalizePermsObj(this.editingUser.permissions, this.editingUser.role),
                assigned_region: String(this.editingUser.assigned_region || '').trim() || 'All Regions'
            };
            const res = await fetch(url, {
                method: isEdit ? 'PUT' : 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(payload)
            });
            const data = await res.json();
            if (!res.ok) { window.gkeNotify?.(data.error || 'Failed to save user', 'error'); return; }
            this.userModalOpen = false;
            this.regionDropdownOpen = false;
            await this.loadUsers();
            await this.loadRegionsAndProjects();
            await this.loadDbMeta();
            this.notify(isEdit ? 'User account updated.' : 'New user account created.');
        },
        openResetPassword(u) {
            this.pwTarget = u;
            this.newPassword = '';
            this.pwModalOpen = true;
        },
        async submitResetPassword() {
            const res = await fetch(`/api/v1/admin/users/${this.pwTarget.id}/reset-password`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ password: this.newPassword })
            });
            const data = await res.json();
            if (!res.ok) { window.gkeNotify?.(data.error || 'Failed to reset password', 'error'); return; }
            this.pwModalOpen = false;
            this.notify(`Password updated for ${this.pwTarget.email}.`);
        },
        async deleteUser(u) {
            if (!confirm(`Delete user ${u.email}?`)) return;
            const res = await fetch(`/api/v1/admin/users/${u.id}`, { method: 'DELETE' });
            const data = await res.json();
            if (!res.ok) { window.gkeNotify?.(data.error || 'Failed to delete user', 'error'); return; }
            await this.loadUsers();
            await this.loadDbMeta();
            this.notify(`User ${u.email} removed.`);
        },
        openEditRow(row) {
            this.editingRowId = row ? row.id : null;
            this.editingRowData = {};
            for (const col of this.editableCols) {
                const rawVal = row ? row[col.name] : '';
                this.editingRowData[col.name] = (rawVal !== null && rawVal !== undefined && typeof rawVal === 'object')
                    ? JSON.stringify(rawVal)
                    : (rawVal ?? '');
            }
            this.rowModalOpen = true;
        },
        async saveTableRow() {
            const isEdit = this.editingRowId !== null;
            const url = isEdit
                ? `/api/v1/admin/db/table/${encodeURIComponent(this.selectedTable)}/${this.editingRowId}`
                : `/api/v1/admin/db/table/${encodeURIComponent(this.selectedTable)}`;
            const res = await fetch(url, {
                method: isEdit ? 'PUT' : 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(this.editingRowData)
            });
            const data = await res.json();
            if (!res.ok) { window.gkeNotify?.(data.error || 'Database update failed', 'error'); return; }
            this.rowModalOpen = false;
            await this.loadTable(this.selectedTable);
            await this.loadDbMeta();
            this.notify(isEdit ? `Updated row #${this.editingRowId} in ${this.selectedTable}.` : `Inserted new row in ${this.selectedTable}.`);
        },
        async deleteTableRow(row) {
            if (!confirm(`Delete row #${row.id} from ${this.selectedTable}?`)) return;
            const res = await fetch(`/api/v1/admin/db/table/${encodeURIComponent(this.selectedTable)}/${row.id}`, { method: 'DELETE' });
            const data = await res.json();
            if (!res.ok) { window.gkeNotify?.(data.error || 'Delete failed', 'error'); return; }
            await this.loadTable(this.selectedTable);
            await this.loadDbMeta();
            this.notify(`Deleted row #${row.id} from ${this.selectedTable}.`);
        }
    };
}
</script>
@endsection

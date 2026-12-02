<!DOCTYPE html>
<html lang="en" class="h-full">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign In | GKE Logistics Hub • DepEd Fulfillment Portal</title>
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
                            500: '#3b82f6',
                            600: '#2563eb',
                            700: '#1d4ed8',
                            800: '#1e40af',
                            900: '#1e3a8a',
                            950: '#0e265c',
                            sidebar: '#0e265c'
                        }
                    }
                }
            }
        }
    </script>
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.13.8/dist/cdn.min.js"></script>
    <script src="https://unpkg.com/lucide@latest"></script>
    <style>[x-cloak] { display: none !important; }</style>
</head>
<body class="h-full bg-slate-950 font-sans antialiased selection:bg-blue-600 selection:text-white" x-data="loginPage()">

    <div class="min-h-screen flex flex-col lg:flex-row">
        <!-- Left Brand Panel (Royal-Blue GKE Aesthetic) -->
        <div class="lg:w-5/12 bg-gradient-to-br from-royal-950 via-royal-900 to-blue-800 text-white p-8 lg:p-12 flex flex-col justify-between relative overflow-hidden">
            <div class="absolute -right-24 -top-24 w-96 h-96 rounded-full bg-blue-500/10 blur-3xl pointer-events-none"></div>
            <div class="absolute -left-24 -bottom-24 w-96 h-96 rounded-full bg-indigo-500/15 blur-3xl pointer-events-none"></div>

            <div class="relative z-10">
                <div class="flex items-center gap-3">
                    <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-blue-500 to-indigo-700 border border-white/25 shadow-lg flex items-center justify-center">
                        <i data-lucide="truck" class="w-7 h-7 text-white"></i>
                    </div>
                    <div>
                        <h1 class="text-xl font-black tracking-tight leading-none">GKE Trucking Services</h1>
                        <p class="text-xs text-blue-200 font-semibold mt-0.5">Logistics Hub &bull; DepEd 2026 Fulfillment</p>
                    </div>
                </div>

                <div class="mt-12 space-y-4">
                    <h2 class="text-3xl lg:text-4xl font-black tracking-tight leading-tight">
                        Nationwide DepEd School Delivery &amp; Audit Platform
                    </h2>
                    <p class="text-sm text-blue-100/90 leading-relaxed max-w-md">
                        Unified dispatch, OSRM road-snapped multi-stop routing, field driver POD watermarking, physical IAR chain-of-custody, and 2-page DepEd billing collages across 9,734 schools.
                    </p>
                </div>

                <!-- Coverage Summary Badges -->
                <div class="mt-8 grid grid-cols-2 gap-3 max-w-md">
                    <div class="p-3.5 rounded-xl bg-white/10 border border-white/15 backdrop-blur-xs">
                        <div class="text-xl font-black text-white">9,734</div>
                        <div class="text-[11px] text-blue-200 font-medium">Indexed DepEd Schools</div>
                    </div>
                    <div class="p-3.5 rounded-xl bg-white/10 border border-white/15 backdrop-blur-xs">
                        <div class="text-xl font-black text-emerald-300">6 Regions</div>
                        <div class="text-[11px] text-blue-200 font-medium">VI, VII, VIII, XI, XII &amp; CARAGA</div>
                    </div>
                </div>
            </div>

            <div class="relative z-10 mt-10 pt-6 border-t border-white/15 flex items-center justify-between text-xs text-blue-200/80">
                <span>Cebu Central Hub &bull; Bais City HQ</span>
                <span class="font-mono text-[11px]">GKE TMS v2.5</span>
            </div>
        </div>

        <!-- Right Authentication Panel -->
        <div class="lg:w-7/12 bg-slate-50 flex items-center justify-center p-6 sm:p-10">
            <div class="w-full max-w-md space-y-6">
                <div class="bg-white rounded-2xl shadow-xl border border-slate-200/90 p-7 sm:p-8">
                    <div class="mb-6">
                        <div class="flex items-center justify-between">
                            <span class="text-[11px] font-black uppercase tracking-wider text-royal-700 bg-royal-50 px-2.5 py-1 rounded-md border border-royal-100">
                                Secure Portal Login
                            </span>
                            <span class="text-[11px] font-semibold text-slate-400">ISO 25010 Auth</span>
                        </div>
                        <h3 class="text-2xl font-black text-slate-900 mt-3">Sign in to your account</h3>
                        <p class="text-xs text-slate-500 mt-1">
                            Enter your GKE credentials. Field Drivers are automatically redirected to the Mobile PWA.
                        </p>
                    </div>

                    <!-- Error Banner -->
                    <div x-show="errorMsg" x-cloak class="mb-4 p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-xs font-semibold flex items-center gap-2">
                        <i data-lucide="alert-circle" class="w-4 h-4 flex-shrink-0"></i>
                        <span x-text="errorMsg"></span>
                    </div>

                    <form @submit.prevent="submitLogin" class="space-y-4">
                        <div>
                            <label class="block text-xs font-bold text-slate-700 mb-1.5">Email Address</label>
                            <div class="relative">
                                <i data-lucide="mail" class="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2"></i>
                                <input type="email" x-model="email" required autocomplete="email"
                                       placeholder="name@gke.ph"
                                       class="w-full pl-10 pr-4 py-2.5 text-sm bg-slate-50 border border-slate-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-royal-600 focus:bg-white transition" />
                            </div>
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-slate-700 mb-1.5">Password</label>
                            <div class="relative">
                                <i data-lucide="lock" class="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2"></i>
                                <input :type="showPassword ? 'text' : 'password'" x-model="password" required autocomplete="current-password"
                                       placeholder="Enter password"
                                       class="w-full pl-10 pr-11 py-2.5 text-sm bg-slate-50 border border-slate-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-royal-600 focus:bg-white transition" />
                                <button type="button" @click="showPassword = !showPassword"
                                        class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-700 p-1">
                                    <i x-show="!showPassword" data-lucide="eye" class="w-4 h-4"></i>
                                    <i x-show="showPassword" data-lucide="eye-off" class="w-4 h-4"></i>
                                </button>
                            </div>
                        </div>

                        <div class="flex items-center justify-between text-xs pt-1">
                            <label class="flex items-center gap-2 cursor-pointer text-slate-600 font-medium">
                                <input type="checkbox" x-model="remember" class="w-4 h-4 rounded text-royal-600 border-slate-300">
                                <span>Keep session active (7 days)</span>
                            </label>
                            <span class="text-slate-400 font-medium">RBAC Enabled</span>
                        </div>

                        <button type="submit" :disabled="loading"
                                class="w-full py-3 bg-gradient-to-r from-royal-900 via-royal-700 to-blue-600 hover:from-royal-950 hover:to-blue-700 text-white font-bold text-sm rounded-xl shadow-lg shadow-blue-900/20 flex items-center justify-center gap-2 transition disabled:opacity-60">
                            <i x-show="!loading" data-lucide="log-in" class="w-4 h-4"></i>
                            <span x-text="loading ? 'Verifying Credentials...' : 'Sign In to GKE Hub'"></span>
                        </button>
                    </form>

                    <!-- Quick Demo Role Accounts -->
                    <div class="mt-6 pt-5 border-t border-slate-200">
                        <div class="flex items-center justify-between mb-3">
                            <span class="text-[11px] font-black uppercase tracking-wider text-slate-500">Quick-Fill Demo Accounts</span>
                            <span class="text-[10px] text-slate-400">Click a role to populate</span>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 text-xs">
                            <button type="button" @click="fillDemo('admin@gke.ph', 'Admin@2026')"
                                    class="p-2.5 rounded-xl border border-slate-200 hover:border-royal-500 hover:bg-royal-50/60 text-left transition group">
                                <div class="flex items-center justify-between">
                                    <span class="font-bold text-slate-800 group-hover:text-royal-800">Super Admin</span>
                                    <span class="px-1.5 py-0.5 text-[9px] font-bold bg-royal-100 text-royal-800 rounded">All Regions</span>
                                </div>
                                <div class="text-[11px] font-mono text-slate-500 mt-0.5">admin@gke.ph</div>
                            </button>

                            <button type="button" @click="fillDemo('coord.r12@gke.ph', 'Coord@2026')"
                                    class="p-2.5 rounded-xl border border-slate-200 hover:border-indigo-500 hover:bg-indigo-50/60 text-left transition group">
                                <div class="flex items-center justify-between">
                                    <span class="font-bold text-slate-800 group-hover:text-indigo-800">Region Coord</span>
                                    <span class="px-1.5 py-0.5 text-[9px] font-bold bg-indigo-100 text-indigo-800 rounded">Region XII</span>
                                </div>
                                <div class="text-[11px] font-mono text-slate-500 mt-0.5">coord.r12@gke.ph</div>
                            </button>

                            <button type="button" @click="fillDemo('warehouse@gke.ph', 'Warehouse@2026')"
                                    class="p-2.5 rounded-xl border border-slate-200 hover:border-amber-500 hover:bg-amber-50/60 text-left transition group">
                                <div class="flex items-center justify-between">
                                    <span class="font-bold text-slate-800 group-hover:text-amber-800">Warehouse Sup.</span>
                                    <span class="px-1.5 py-0.5 text-[9px] font-bold bg-amber-100 text-amber-800 rounded">Hub Vault</span>
                                </div>
                                <div class="text-[11px] font-mono text-slate-500 mt-0.5">warehouse@gke.ph</div>
                            </button>

                            <button type="button" @click="fillDemo('driver1@gke.ph', 'Driver@2026')"
                                    class="p-2.5 rounded-xl border border-slate-200 hover:border-emerald-500 hover:bg-emerald-50/60 text-left transition group">
                                <div class="flex items-center justify-between">
                                    <span class="font-bold text-slate-800 group-hover:text-emerald-800">Field Driver</span>
                                    <span class="px-1.5 py-0.5 text-[9px] font-bold bg-emerald-100 text-emerald-800 rounded">&rarr; PWA</span>
                                </div>
                                <div class="text-[11px] font-mono text-slate-500 mt-0.5">driver1@gke.ph</div>
                            </button>
                        </div>
                    </div>
                </div>

                <p class="text-center text-[11px] text-slate-500">
                    Protected by GKE Session Token &amp; Role Scope Verification &bull; Cloud DB Ready (PostgreSQL / MySQL / SQLite)
                </p>
            </div>
        </div>
    </div>

    <script>
        function loginPage() {
            return {
                email: 'admin@gke.ph',
                password: '',
                remember: true,
                showPassword: false,
                loading: false,
                errorMsg: '',
                fillDemo(e, p) {
                    this.email = e;
                    this.password = p;
                    this.errorMsg = '';
                },
                async submitLogin() {
                    this.loading = true;
                    this.errorMsg = '';
                    try {
                        const res = await fetch('/api/v1/auth/login', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify({ email: this.email, password: this.password, remember: this.remember })
                        });
                        const data = await res.json();
                        if (!res.ok) {
                            this.errorMsg = data.error || 'Invalid email or password.';
                            this.loading = false;
                            return;
                        }
                        const params = new URLSearchParams(window.location.search);
                        const next = params.get('next');
                        if (data.user.role === 'Field Driver') {
                            window.location.href = '/driver/pwa';
                        } else if (next && next.startsWith('/')) {
                            window.location.href = next;
                        } else {
                            window.location.href = data.redirect || '/dashboard';
                        }
                    } catch (err) {
                        this.errorMsg = 'Unable to connect to GKE Auth Server.';
                        this.loading = false;
                    }
                }
            };
        }
        document.addEventListener('DOMContentLoaded', () => lucide.createIcons());
    </script>
</body>
</html>

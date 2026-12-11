<!DOCTYPE html>
<html lang="en" class="h-full">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" href="/images/cleangkelogo.png">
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
<body class="h-full bg-slate-950 font-sans antialiased selection:bg-blue-600 selection:text-white" x-data="loginPage()" x-init="init()">

    <div class="min-h-screen flex flex-col lg:flex-row">
        <!-- Left Brand Panel (Royal-Blue GKE Aesthetic) -->
        <div class="lg:w-5/12 bg-gradient-to-br from-royal-950 via-royal-900 to-blue-800 text-white p-8 lg:p-12 flex flex-col justify-between relative overflow-hidden">
            <div class="absolute -right-24 -top-24 w-96 h-96 rounded-full bg-blue-500/10 blur-3xl pointer-events-none"></div>
            <div class="absolute -left-24 -bottom-24 w-96 h-96 rounded-full bg-indigo-500/15 blur-3xl pointer-events-none"></div>

            <div class="relative z-10">
                <div class="flex flex-col items-start gap-3">
                    <div class="w-16 h-16 rounded-full bg-white border-2 border-white/40 shadow-xl flex items-center justify-center overflow-hidden">
                        <img src="/images/cleangkelogo.png" alt="GKE Trucking Services Logo"
                             class="w-full h-full object-cover rounded-full"
                             onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">
                        <span class="hidden w-full h-full rounded-full bg-gradient-to-br from-blue-600 to-indigo-800 text-white font-black text-base items-center justify-center">GKE</span>
                    </div>
                    <div>
                        <h1 class="text-xl font-black tracking-tight leading-none">GKE Trucking Services</h1>
                        <p class="text-xs text-blue-200 font-semibold mt-1">Logistics Hub &bull; DepEd 2026 Fulfillment</p>
                    </div>
                </div>

                <div class="mt-12 space-y-4">
                    <h2 class="text-3xl lg:text-4xl font-black tracking-tight leading-tight">
                        Nationwide DepEd School Delivery &amp; Audit Platform
                    </h2>
                    <p class="text-sm text-blue-100/90 leading-relaxed max-w-md">
                        Unified dispatch, OSRM road-snapped multi-stop routing, field driver POD watermarking, physical IAR chain-of-custody, and 2-page DepEd billing collages across nationwide DepEd beneficiary schools.
                    </p>
                </div>

                <!-- Coverage Summary Badges -->
                <div class="mt-8 grid grid-cols-2 gap-3 max-w-md">
                    <div class="p-3.5 rounded-xl bg-white/10 border border-white/15 backdrop-blur-xs">
                        <div class="text-xl font-black text-white" x-text="totalSchoolsCount > 0 ? totalSchoolsCount.toLocaleString() : '3,685'">3,685</div>
                        <div class="text-[11px] text-blue-200 font-medium">Indexed Beneficiary Schools</div>
                    </div>
                    <div class="p-3.5 rounded-xl bg-white/10 border border-white/15 backdrop-blur-xs">
                        <div class="text-xl font-black text-emerald-300" x-text="(projects.length || 3) + ' Contracts'">3 Contracts</div>
                        <div class="text-[11px] text-blue-200 font-medium">Multi-Project Dynamic Regions</div>
                    </div>
                </div>
            </div>

            <div class="relative z-10 mt-10 pt-6 border-t border-white/15 flex items-center justify-between text-xs text-blue-200/80">
                <span>Cebu City HQ &bull; Brgy. Tiguman, Digos City Hub</span>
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
                            <span class="text-[11px] font-semibold text-slate-400">Role-Based Access</span>
                        </div>
                        <h3 class="text-2xl font-black text-slate-900 mt-3">Sign in to your account</h3>
                        <p class="text-xs text-slate-500 mt-1">
                            Enter your GKE Logistics Hub Admin or Coordinator credentials to access the portal.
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
                                       placeholder="Enter your email address"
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

                        <div>
                            <label class="block text-xs font-bold text-slate-700 mb-1.5">
                                Workspace / Contract <span class="text-slate-400 font-normal">(Optional)</span>
                            </label>
                            <div class="relative">
                                <i data-lucide="briefcase" class="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2"></i>
                                <select x-model="selectedProjectId"
                                        class="w-full pl-10 pr-4 py-2.5 text-sm bg-slate-50 border border-slate-300 rounded-xl font-semibold text-slate-800 focus:outline-none focus:ring-2 focus:ring-royal-600 focus:bg-white transition">
                                    <option value="">Default Active Workspace</option>
                                    <template x-for="p in projects" :key="p.id">
                                        <option :value="String(p.id)"
                                                x-text="p.code + ' — ' + p.name + ' (' + (p.school_count || 0).toLocaleString() + ' schools)'"></option>
                                    </template>
                                </select>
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
                email: '',
                password: '',
                selectedProjectId: '',
                projects: [],
                remember: true,
                showPassword: false,
                loading: false,
                errorMsg: '',
                get totalSchoolsCount() {
                    return this.projects.reduce((s, p) => s + Number(p.school_count || 0), 0);
                },
                async init() {
                    try {
                        const res = await fetch('/api/v1/projects/public');
                        if (res.ok) {
                            const data = await res.json();
                            this.projects = data.projects || [];
                        }
                    } catch (_) {}
                    this.$nextTick(() => lucide.createIcons());
                },
                async submitLogin() {
                    this.loading = true;
                    this.errorMsg = '';
                    try {
                        const payload = {
                            email: this.email.trim(),
                            password: this.password,
                            remember: this.remember,
                            app_mode: 'admin'
                        };
                        if (this.selectedProjectId) {
                            payload.project_id = Number(this.selectedProjectId);
                        }
                        const res = await fetch('/api/v1/auth/login', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify(payload)
                        });
                        const data = await res.json();
                        if (!res.ok) {
                            this.errorMsg = data.error || 'Invalid email or password.';
                            this.loading = false;
                            return;
                        }
                        const params = new URLSearchParams(window.location.search);
                        const next = params.get('next');
                        if (next && next.startsWith('/') && !next.startsWith('//')) {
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

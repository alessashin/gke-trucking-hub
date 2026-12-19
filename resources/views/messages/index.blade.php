@extends('layouts.admin')

@section('title', 'Operations Chat — Messenger')
@section('page_title', 'Operations Chat & Live Dispatch Messenger')

@section('content')
<div class="h-[calc(100vh-7.5rem)] bg-white rounded-2xl border border-slate-200/90 shadow-sm overflow-hidden flex"
     x-data="operationsChatApp()" x-init="init()">

    <!-- ================================================================= -->
    <!-- LEFT PANE: ACTIVE NOW + PINNED GROUP CHATS + DIRECT MESSAGES      -->
    <!-- ================================================================= -->
    <section class="w-80 lg:w-96 flex-shrink-0 border-r border-slate-200 flex flex-col bg-slate-50/70">

        <!-- Left Header + Search -->
        <div class="p-4 bg-white border-b border-slate-200 space-y-3">
            <div class="flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <div class="w-8 h-8 rounded-xl bg-royal-700 text-white flex items-center justify-center shadow-xs">
                        <i data-lucide="messages-square" class="w-4 h-4"></i>
                    </div>
                    <div>
                        <h3 class="text-sm font-black text-slate-900 leading-tight">Operations Chat</h3>
                        <p class="text-[10px] font-semibold text-emerald-600 flex items-center gap-1">
                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
                            <span x-text="onlineUsersOnly.length + ' Active Now • ' + (activeProject?.code || 'SME2')"></span>
                        </p>
                    </div>
                </div>
                <button @click="showNewDmPicker = !showNewDmPicker"
                        class="px-2.5 py-1.5 bg-royal-50 hover:bg-royal-100 text-royal-800 border border-royal-200 rounded-lg text-[11px] font-bold flex items-center gap-1 transition"
                        title="Start a direct message">
                    <i data-lucide="square-pen" class="w-3.5 h-3.5"></i>
                    <span>New DM</span>
                </button>
            </div>

            <!-- Search Channels & People -->
            <div class="relative">
                <i data-lucide="search" class="w-3.5 h-3.5 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2"></i>
                <input type="text" x-model="sidebarSearch" placeholder="Search channels, regions, drivers..."
                       class="w-full pl-8 pr-3 py-2 text-xs bg-slate-100 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-royal-500 focus:bg-white transition">
            </div>

            <!-- New DM Directory Quick Picker -->
            <div x-show="showNewDmPicker" x-cloak x-transition
                 class="bg-white border border-royal-200 rounded-xl shadow-md overflow-hidden">
                <div class="px-3 py-2 bg-royal-50 border-b border-royal-100 flex items-center justify-between text-[10px] font-black uppercase text-royal-800">
                    <span>Start Direct Message</span>
                    <button @click="showNewDmPicker = false" class="text-slate-500 hover:text-slate-800">&times;</button>
                </div>
                <div class="max-h-44 overflow-y-auto divide-y divide-slate-100">
                    <template x-for="u in peerDirectory" :key="'dir-' + u.id">
                        <button @click="startDirectMessage(u.id); showNewDmPicker = false"
                                class="w-full px-3 py-2 text-left hover:bg-blue-50 flex items-center justify-between gap-2 transition">
                            <div class="flex items-center gap-2 min-w-0">
                                <div class="relative flex-shrink-0">
                                    <div class="w-7 h-7 rounded-full bg-royal-700 text-white text-[11px] font-black flex items-center justify-center"
                                         x-text="(u.name || 'U').charAt(0).toUpperCase()"></div>
                                    <span class="absolute -bottom-0.5 -right-0.5 w-2.5 h-2.5 rounded-full border-2 border-white"
                                          :class="u.is_online ? 'bg-emerald-500' : 'bg-slate-300'"></span>
                                </div>
                                <div class="min-w-0">
                                    <div class="text-xs font-bold text-slate-900 truncate" x-text="u.name"></div>
                                    <div class="text-[10px] text-slate-500 truncate" x-text="u.role_badge"></div>
                                </div>
                            </div>
                            <span class="text-[10px] font-bold text-royal-600 flex-shrink-0">Message &rarr;</span>
                        </button>
                    </template>
                </div>
            </div>
        </div>

        <!-- ACTIVE NOW HORIZONTAL AVATAR STRIP -->
        <div class="px-4 py-3 bg-white border-b border-slate-200">
            <div class="flex items-center justify-between mb-2">
                <span class="text-[10px] font-black uppercase tracking-wider text-slate-400">Active Now</span>
                <span class="text-[10px] font-bold text-emerald-700" x-text="onlineUsersOnly.length + ' Online'"></span>
            </div>
            <div class="flex items-center gap-2.5 overflow-x-auto pb-1">
                <template x-for="u in onlineUsers" :key="'pres-' + u.id">
                    <button type="button"
                            @click="if (Number(u.id) !== Number(authUser?.id)) startDirectMessage(u.id)"
                            class="flex flex-col items-center w-14 flex-shrink-0 group"
                            :title="u.name + ' (' + u.role_badge + ')' + (u.is_online ? ' — Online' : ' — Offline')">
                        <div class="relative">
                            <div class="w-10 h-10 rounded-full font-black text-xs text-white flex items-center justify-center shadow-xs transition group-hover:scale-105"
                                 :class="avatarColorClass(u.role)"
                                 x-text="initials(u.name)"></div>
                            <span class="absolute bottom-0 right-0 w-3 h-3 rounded-full border-2 border-white"
                                  :class="u.is_online ? 'bg-emerald-500' : 'bg-slate-300'"></span>
                        </div>
                        <span class="mt-1 text-[10px] font-semibold text-slate-700 truncate w-full text-center"
                              x-text="firstName(u.name)"></span>
                    </button>
                </template>
            </div>
        </div>

        <!-- SCROLLABLE CHANNELS & DIRECT MESSAGES LIST -->
        <div class="flex-1 overflow-y-auto p-3 space-y-4">

            <!-- IMPORTANT / PRIORITY MESSAGES (Always visible at top regardless of region filter) -->
            <div class="rounded-xl border overflow-hidden shadow-2xs"
                 :class="priorityUnreadCount > 0 ? 'border-rose-300 bg-rose-50/70' : 'border-amber-200 bg-amber-50/50'">
                <div class="px-3 py-2 flex items-center justify-between gap-2 border-b"
                     :class="priorityUnreadCount > 0 ? 'bg-rose-600 text-white border-rose-700' : 'bg-amber-100/90 text-amber-950 border-amber-200'">
                    <div class="flex items-center gap-1.5 min-w-0">
                        <i data-lucide="alert-triangle" class="w-3.5 h-3.5 flex-shrink-0"></i>
                        <span class="text-[10px] font-black uppercase tracking-wider truncate">Important / Priority Messages</span>
                    </div>
                    <div class="flex items-center gap-1 flex-shrink-0">
                        <span x-show="priorityUnreadCount > 0"
                              class="px-1.5 py-0.5 min-w-[18px] text-center rounded-full text-[9px] font-black bg-white text-rose-700"
                              x-text="priorityUnreadCount + ' Unread'"></span>
                        <span x-show="priorityUnreadCount === 0"
                              class="px-1.5 py-0.5 rounded-full text-[9px] font-bold bg-white/80 text-amber-900"
                              x-text="priorityMessages.length"></span>
                    </div>
                </div>

                <div x-show="priorityMessages.length === 0" class="px-3 py-2.5 text-[11px] text-slate-500 bg-white/80">
                    No urgent alerts right now. Delay reports, roadblocks, and flagged deliveries appear here automatically across all regions.
                </div>

                <div x-show="priorityMessages.length > 0" class="divide-y divide-rose-100/80 max-h-64 overflow-y-auto bg-white">
                    <template x-for="pm in priorityMessages" :key="pm.id">
                        <div class="w-full px-3 py-2 text-left hover:bg-rose-50/70 transition flex items-start gap-2"
                             :class="pm.is_unread ? 'bg-rose-50/40' : ''">
                            <span class="text-sm leading-none mt-0.5 flex-shrink-0" x-text="pm.priority_icon || '⚠️'"></span>
                            <div class="flex-1 min-w-0">
                                <button type="button" @click="openPriorityMessage(pm)" class="w-full text-left">
                                    <div class="flex items-center justify-between gap-1">
                                        <div class="flex flex-wrap items-center gap-1 min-w-0">
                                            <span class="px-1.5 py-0.5 rounded text-[9px] font-black uppercase flex-shrink-0"
                                                  :class="pm.priority_severity === 'critical' ? 'bg-rose-100 text-rose-800' : 'bg-amber-100 text-amber-900'"
                                                  x-text="pm.priority_tag"></span>
                                            <span x-show="pm.resolution_status"
                                                  class="px-1.5 py-0.5 rounded-full text-[9px] font-black border"
                                                  :class="resolutionStatusClass(pm.resolution_status)"
                                                  x-text="pm.resolution_status"></span>
                                            <span x-show="pm.region && pm.region !== 'All Regions'"
                                                  class="px-1 py-0.5 rounded bg-royal-50 text-royal-800 text-[9px] font-bold truncate"
                                                  x-text="pm.region"></span>
                                        </div>
                                        <div class="flex items-center gap-1 flex-shrink-0">
                                            <span x-show="pm.is_unread" class="w-2 h-2 rounded-full bg-rose-600"></span>
                                            <span class="text-[9px] text-slate-400 font-mono" x-text="shortTime(pm.created_at)"></span>
                                        </div>
                                    </div>
                                    <p class="text-[11px] text-slate-800 mt-1 line-clamp-2"
                                       :class="pm.is_unread ? 'font-bold' : 'font-medium'"
                                       x-text="(pm.sender_name ? firstName(pm.sender_name) + ': ' : '') + pm.message"></p>
                                    <div class="text-[9px] text-slate-400 mt-0.5 truncate" x-text="pm.channel_name"></div>
                                </button>
                                <div x-show="pm.delay_id && pm.resolution_status !== 'Resolved' && !isDriver" class="mt-1.5 flex items-center gap-1.5">
                                    <button type="button" @click="openBackupHelper(pm)"
                                            class="px-2 py-1 rounded-md bg-amber-600 hover:bg-amber-700 text-white text-[9px] font-black transition">
                                        Find Available Backup
                                    </button>
                                    <span x-show="pm.backup_driver_name" class="text-[9px] font-bold text-sky-800 truncate"
                                          x-text="'Backup: ' + pm.backup_driver_name"></span>
                                </div>
                            </div>
                        </div>
                    </template>
                </div>
            </div>

            <!-- PINNED GROUP CHATS -->
            <div>
                <div class="px-2 pb-1.5 flex items-center justify-between text-[10px] font-black uppercase tracking-wider text-slate-400">
                    <span>Pinned Group Chats (<span x-text="filteredGroupChannels.length"></span>)</span>
                    <span class="text-royal-600" x-text="activeProject?.code || ''"></span>
                </div>
                <div class="space-y-1">
                    <template x-for="ch in filteredGroupChannels" :key="'grp-' + ch.id">
                        <button type="button" @click="selectChannel(ch)"
                                class="w-full px-3 py-2.5 rounded-xl text-left flex items-center gap-3 transition"
                                :class="Number(activeChannel?.id) === Number(ch.id)
                                    ? 'bg-royal-700 text-white shadow-sm'
                                    : 'bg-white hover:bg-blue-50/70 text-slate-800 border border-slate-200/70'">
                            <div class="w-9 h-9 rounded-xl flex items-center justify-center flex-shrink-0 font-black text-xs"
                                 :class="Number(activeChannel?.id) === Number(ch.id)
                                     ? 'bg-white/20 text-white'
                                     : (ch.type === 'all_coordinators' ? 'bg-indigo-100 text-indigo-700' : 'bg-royal-50 text-royal-700')">
                                <i x-show="ch.type === 'all_coordinators'" data-lucide="shield-check" class="w-4 h-4"></i>
                                <span x-show="ch.type !== 'all_coordinators'">#</span>
                            </div>
                            <div class="flex-1 min-w-0">
                                <div class="flex items-center justify-between gap-1">
                                    <span class="text-xs font-bold truncate" x-text="ch.name"></span>
                                    <span class="text-[10px] flex-shrink-0"
                                          :class="Number(activeChannel?.id) === Number(ch.id) ? 'text-blue-200' : 'text-slate-400'"
                                          x-text="shortTime(ch.last_message_at)"></span>
                                </div>
                                <div class="flex items-center justify-between gap-2 mt-0.5">
                                    <p class="text-[11px] truncate"
                                       :class="Number(activeChannel?.id) === Number(ch.id) ? 'text-blue-100' : 'text-slate-500'"
                                       x-text="ch.last_message ? ((ch.last_sender_name ? firstName(ch.last_sender_name) + ': ' : '') + ch.last_message) : (ch.type === 'all_coordinators' ? 'HQ & Coordinators broadcast channel' : 'Regional operations group chat')"></p>
                                    <span x-show="ch.unread_count > 0"
                                          class="px-1.5 py-0.5 min-w-[18px] text-center rounded-full text-[10px] font-black bg-rose-500 text-white flex-shrink-0"
                                          x-text="ch.unread_count"></span>
                                </div>
                            </div>
                        </button>
                    </template>
                    <div x-show="loaded && !isDriver && groupChannels.filter(c => c.type === 'region_gc').length === 0" x-cloak
                         class="px-3 py-2.5 bg-blue-50/70 rounded-xl border border-dashed border-royal-200 text-[11px] text-royal-800">
                        No regions loaded yet &mdash; Upload this contract's Excel file to populate its regions and regional group chats (<code class="font-mono"># [Region] GC</code>).
                    </div>
                </div>
            </div>

            <!-- DIRECT MESSAGES -->
            <div>
                <div class="px-2 pb-1.5 flex items-center justify-between text-[10px] font-black uppercase tracking-wider text-slate-400">
                    <span>Direct Messages (<span x-text="filteredDirectChannels.length"></span>)</span>
                    <button @click="showNewDmPicker = true" class="text-royal-600 hover:underline font-bold">+ Message</button>
                </div>

                <div x-show="filteredDirectChannels.length === 0" class="px-3 py-4 bg-white rounded-xl border border-dashed border-slate-200 text-center text-[11px] text-slate-400">
                    Click any avatar in <strong>Active Now</strong> or <strong>+ New DM</strong> to start a 1-on-1 chat.
                </div>

                <div class="space-y-1">
                    <template x-for="dm in filteredDirectChannels" :key="'dm-' + dm.id">
                        <button type="button" @click="selectChannel(dm)"
                                class="w-full px-3 py-2.5 rounded-xl text-left flex items-center gap-3 transition"
                                :class="Number(activeChannel?.id) === Number(dm.id)
                                    ? 'bg-royal-700 text-white shadow-sm'
                                    : 'bg-white hover:bg-blue-50/70 text-slate-800 border border-slate-200/70'">
                            <div class="relative flex-shrink-0">
                                <div class="w-9 h-9 rounded-full font-black text-xs text-white flex items-center justify-center"
                                     :class="avatarColorClass(dm.peer_role)"
                                     x-text="initials(dm.peer_name)"></div>
                                <span class="absolute -bottom-0.5 -right-0.5 w-2.5 h-2.5 rounded-full border-2 border-white"
                                      :class="dm.peer_online ? 'bg-emerald-500' : 'bg-slate-300'"></span>
                            </div>
                            <div class="flex-1 min-w-0">
                                <div class="flex items-center justify-between gap-1">
                                    <span class="text-xs font-bold truncate" x-text="dm.peer_name"></span>
                                    <span class="text-[10px] flex-shrink-0"
                                          :class="Number(activeChannel?.id) === Number(dm.id) ? 'text-blue-200' : 'text-slate-400'"
                                          x-text="shortTime(dm.last_message_at)"></span>
                                </div>
                                <div class="flex items-center justify-between gap-2 mt-0.5">
                                    <p class="text-[11px] truncate"
                                       :class="Number(activeChannel?.id) === Number(dm.id) ? 'text-blue-100' : 'text-slate-500'"
                                       x-text="dm.last_message || dm.peer_role_badge"></p>
                                    <span x-show="dm.unread_count > 0"
                                          class="px-1.5 py-0.5 min-w-[18px] text-center rounded-full text-[10px] font-black bg-rose-500 text-white flex-shrink-0"
                                          x-text="dm.unread_count"></span>
                                </div>
                            </div>
                        </button>
                    </template>
                </div>
            </div>
        </div>
    </section>

    <!-- ================================================================= -->
    <!-- RIGHT PANE: LIVE CONVERSATION STREAM + QUICK REFERENCE TAGGER     -->
    <!-- ================================================================= -->
    <section class="flex-1 flex flex-col min-w-0 bg-white">

        <!-- Conversation Header -->
        <div class="px-5 py-3.5 border-b border-slate-200 bg-white flex items-center justify-between gap-3">
            <div class="flex items-center gap-3 min-w-0" x-show="activeChannel">
                <div class="relative flex-shrink-0">
                    <div class="w-10 h-10 rounded-xl font-black text-sm text-white flex items-center justify-center shadow-xs"
                         :class="activeChannel?.type === 'direct' ? avatarColorClass(activeChannel?.peer_role) : (activeChannel?.type === 'all_coordinators' ? 'bg-indigo-700' : 'bg-royal-700')">
                        <span x-text="activeChannel?.type === 'direct' ? initials(activeChannel?.peer_name) : (activeChannel?.type === 'all_coordinators' ? 'HQ' : '#')"></span>
                    </div>
                    <span x-show="activeChannel?.type === 'direct'"
                          class="absolute -bottom-0.5 -right-0.5 w-3 h-3 rounded-full border-2 border-white"
                          :class="activeChannel?.peer_online ? 'bg-emerald-500' : 'bg-slate-300'"></span>
                </div>
                <div class="min-w-0">
                    <div class="flex items-center gap-2">
                        <h3 class="text-sm font-black text-slate-900 truncate"
                            x-text="activeChannel?.type === 'direct' ? activeChannel?.peer_name : activeChannel?.name"></h3>
                        <span x-show="activeChannel?.type === 'direct' && activeChannel?.peer_role_badge"
                              class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-royal-50 text-royal-800 border border-royal-200 flex-shrink-0"
                              x-text="activeChannel?.peer_role_badge"></span>
                        <span x-show="activeChannel?.type === 'all_coordinators'"
                              class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-indigo-100 text-indigo-800 flex-shrink-0">
                            Staff &amp; HQ Only
                        </span>
                    </div>
                    <p class="text-[11px] text-slate-500 truncate">
                        <span x-show="activeChannel?.type === 'direct'"
                              x-text="activeChannel?.peer_online ? '● Active now • Direct Message' : 'Offline • Direct Message'"></span>
                        <span x-show="activeChannel?.type !== 'direct'"
                              x-text="(activeProject?.code || 'SME2') + ' Workspace • ' + (activeChannel?.member_count || onlineUsers.length) + ' member(s)'"></span>
                    </p>
                </div>
            </div>

            <div class="flex items-center gap-2 flex-shrink-0">
                <span class="hidden sm:inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
                    <span x-text="sseConnected ? 'Live SSE + 3s Sync' : 'Live 3s Sync'"></span>
                </span>
            </div>
        </div>

        <!-- Messages Feed -->
        <div id="messengerFeed" class="flex-1 overflow-y-auto p-5 space-y-3.5 bg-slate-50/70">
            <template x-if="!activeChannel">
                <div class="h-full flex flex-col items-center justify-center text-slate-400 text-xs space-y-2">
                    <i data-lucide="messages-square" class="w-10 h-10 text-slate-300"></i>
                    <p class="font-bold text-slate-500">Select a Group Chat or Direct Message to begin.</p>
                </div>
            </template>

            <template x-if="activeChannel && messages.length === 0 && !loadingMessages">
                <div class="h-full flex flex-col items-center justify-center text-slate-400 text-xs space-y-2 py-12">
                    <div class="w-12 h-12 rounded-2xl bg-royal-50 text-royal-600 flex items-center justify-center">
                        <i data-lucide="message-circle-plus" class="w-6 h-6"></i>
                    </div>
                    <p class="font-bold text-slate-700"
                       x-text="'Start the conversation in ' + (activeChannel.type === 'direct' ? activeChannel.peer_name : activeChannel.name)"></p>
                    <p class="text-[11px] text-slate-400 max-w-sm text-center">
                        Tag DepEd schools or shipment tracking numbers using the quick reference button below.
                    </p>
                </div>
            </template>

            <template x-for="m in messages" :key="m.id">
                <div class="flex items-end gap-2.5" :class="Number(m.sender_id) === Number(authUser?.id) ? 'justify-end' : 'justify-start'">
                    <!-- Peer Avatar -->
                    <div x-show="Number(m.sender_id) !== Number(authUser?.id)"
                         class="w-8 h-8 rounded-full font-black text-[11px] text-white flex items-center justify-center flex-shrink-0 shadow-xs"
                         :class="avatarColorClass(m.sender_role)"
                         x-text="initials(m.sender_name)"></div>

                    <div class="max-w-[74%] flex flex-col" :class="Number(m.sender_id) === Number(authUser?.id) ? 'items-end' : 'items-start'">
                        <!-- Sender Name + Role Badge + Timestamp -->
                        <div class="flex flex-wrap items-center gap-1.5 mb-1 px-1">
                            <span class="text-[11px] font-bold text-slate-700" x-text="m.sender_name"></span>
                            <span class="px-1.5 py-0.5 rounded text-[9px] font-black uppercase tracking-wide"
                                  :class="roleBadgeClass(m.sender_role)"
                                  x-text="m.role_badge || m.sender_role"></span>
                            <span class="text-[10px] text-slate-400 font-mono" x-text="formatTimestamp(m.created_at)"></span>
                        </div>

                        <!-- Message Bubble -->
                        <div class="px-4 py-2.5 rounded-2xl text-xs leading-relaxed shadow-xs break-words"
                             :class="isPriorityText(m.message)
                                 ? (Number(m.sender_id) === Number(authUser?.id)
                                     ? 'bg-rose-700 text-white rounded-br-sm ring-2 ring-rose-300'
                                     : 'bg-rose-50 border-2 border-rose-300 text-rose-950 rounded-bl-sm')
                                 : (Number(m.sender_id) === Number(authUser?.id)
                                     ? 'bg-royal-700 text-white rounded-br-sm'
                                     : 'bg-white border border-slate-200/90 text-slate-800 rounded-bl-sm')">
                            <div x-show="isPriorityText(m.message)" class="mb-1 inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[9px] font-black uppercase"
                                 :class="Number(m.sender_id) === Number(authUser?.id) ? 'bg-white/20 text-white' : 'bg-rose-600 text-white'">
                                <span>&#9888; Priority Alert</span>
                            </div>
                            <div x-html="renderMessageHtml(m.message, Number(m.sender_id) === Number(authUser?.id))"></div>
                            <template x-if="m.attachment_url">
                                <a :href="m.attachment_url" target="_blank" rel="noopener noreferrer"
                                   class="mt-2 inline-flex items-center gap-1 text-[11px] font-bold underline"
                                   :class="Number(m.sender_id) === Number(authUser?.id) ? 'text-sky-200' : 'text-royal-700'">
                                    <i data-lucide="paperclip" class="w-3 h-3"></i>
                                    <span>View Attachment</span>
                                </a>
                            </template>
                        </div>

                        <!-- Read Receipt on Own Messages -->
                        <div x-show="Number(m.sender_id) === Number(authUser?.id)" class="text-[9px] text-slate-400 mt-0.5 px-1 font-semibold">
                            <span x-text="m.is_read ? '✓✓ Read' : '✓ Sent'"></span>
                        </div>
                    </div>
                </div>
            </template>
        </div>

        <!-- Quick School / Shipment Reference Picker Popover -->
        <div x-show="refPickerOpen" x-cloak x-transition
             class="mx-4 mb-2 bg-white border border-royal-200 rounded-xl shadow-lg overflow-hidden text-xs">
            <div class="px-3.5 py-2 bg-royal-50 border-b border-royal-100 flex items-center justify-between gap-2">
                <div class="flex items-center gap-2 flex-1">
                    <i data-lucide="tag" class="w-3.5 h-3.5 text-royal-700"></i>
                    <input type="text" x-model="refQuery" @input.debounce.200ms="searchReferences()"
                           placeholder="Search School ID / Name or Shipment Tracking # to tag..."
                           class="flex-1 bg-white px-2.5 py-1 border border-royal-200 rounded-lg text-xs focus:outline-none focus:ring-2 focus:ring-royal-500">
                </div>
                <button @click="refPickerOpen = false" class="text-slate-500 hover:text-slate-800 font-black px-1">&times;</button>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 divide-y sm:divide-y-0 sm:divide-x divide-slate-100 max-h-48 overflow-y-auto">
                <div class="p-2 space-y-1">
                    <div class="text-[10px] font-black uppercase text-slate-400 px-1.5">Schools (<span x-text="activeProject?.code || ''"></span>)</div>
                    <template x-for="sc in refSchools" :key="'ref-s-' + sc.id">
                        <button type="button" @click="insertReference(`[School #${sc.school_id}: ${sc.school_name}]`)"
                                class="w-full text-left px-2 py-1.5 rounded-lg hover:bg-blue-50 transition">
                            <div class="font-bold text-slate-900 truncate">
                                <span class="font-mono text-royal-700" x-text="sc.school_id"></span>
                                <span x-text="' — ' + sc.school_name"></span>
                            </div>
                            <div class="text-[10px] text-slate-500 truncate" x-text="sc.municipality + ', ' + sc.division + ' (' + sc.region + ')'"></div>
                        </button>
                    </template>
                    <div x-show="refSchools.length === 0" class="px-2 py-2 text-[11px] text-slate-400">No matching schools in this project.</div>
                </div>
                <div class="p-2 space-y-1">
                    <div class="text-[10px] font-black uppercase text-slate-400 px-1.5">Shipments</div>
                    <template x-for="sh in refShipments" :key="'ref-sh-' + sh.id">
                        <button type="button" @click="insertReference(`[Shipment ${sh.tracking_number}: ${sh.driver_name} (${sh.vehicle_plate})]`)"
                                class="w-full text-left px-2 py-1.5 rounded-lg hover:bg-emerald-50 transition">
                            <div class="font-bold text-emerald-800 font-mono truncate" x-text="sh.tracking_number"></div>
                            <div class="text-[10px] text-slate-500 truncate" x-text="sh.driver_name + ' • ' + sh.vehicle_plate + ' • ' + sh.status"></div>
                        </button>
                    </template>
                    <div x-show="refShipments.length === 0" class="px-2 py-2 text-[11px] text-slate-400">No shipments in this project.</div>
                </div>
            </div>
        </div>

        <!-- Composer Footer -->
        <form @submit.prevent="sendMessage()" class="p-3.5 bg-white border-t border-slate-200 flex items-center gap-2">
            <button type="button" @click="toggleRefPicker()"
                    class="px-3 py-2.5 rounded-xl border text-xs font-bold flex items-center gap-1.5 transition flex-shrink-0"
                    :class="refPickerOpen ? 'bg-royal-100 border-royal-300 text-royal-900' : 'bg-slate-100 hover:bg-slate-200 border-slate-200 text-slate-700'"
                    title="Insert School or Shipment Reference Tag">
                <i data-lucide="hash" class="w-3.5 h-3.5"></i>
                <span class="hidden sm:inline">Tag School / Shipment</span>
            </button>

            <button type="button" @click="markUrgent = !markUrgent"
                    class="px-3 py-2.5 rounded-xl border text-xs font-bold flex items-center gap-1.5 transition flex-shrink-0"
                    :class="markUrgent ? 'bg-rose-600 border-rose-700 text-white shadow-xs' : 'bg-slate-100 hover:bg-rose-50 border-slate-200 text-slate-700 hover:text-rose-700'"
                    title="Flag this message as Important / Priority">
                <i data-lucide="alert-triangle" class="w-3.5 h-3.5"></i>
                <span class="hidden sm:inline" x-text="markUrgent ? 'Urgent ON' : 'Urgent'"></span>
            </button>

            <input type="text" x-ref="composerInput" x-model="draftText" :disabled="!activeChannel || sending"
                   :placeholder="activeChannel ? ('Message ' + (activeChannel.type === 'direct' ? activeChannel.peer_name : activeChannel.name) + '...') : 'Select a channel...'"
                   class="flex-1 px-4 py-2.5 text-xs bg-slate-100 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-royal-500 focus:bg-white transition">

            <button type="submit" :disabled="!activeChannel || !draftText.trim() || sending"
                    class="px-4 py-2.5 bg-royal-700 hover:bg-royal-800 text-white rounded-xl text-xs font-bold flex items-center gap-1.5 shadow-xs disabled:opacity-40 transition flex-shrink-0">
                <i data-lucide="send" class="w-3.5 h-3.5"></i>
                <span>Send</span>
            </button>
        </form>
    </section>

    <!-- MODAL: FIND AVAILABLE BACKUP & RESOLVE DELAY INCIDENT -->
    <div x-show="backupModalOpen" x-cloak @keydown.escape.window="if (backupModalOpen) backupModalOpen = false"
         class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/55 backdrop-blur-xs">
        <div @click.away="backupModalOpen = false"
             class="w-full max-w-xl bg-white rounded-2xl shadow-2xl border border-slate-200 overflow-hidden max-h-[90vh] flex flex-col">
            <div class="px-5 py-3.5 bg-gradient-to-r from-amber-600 via-royal-800 to-royal-sidebar text-white flex items-center justify-between">
                <div>
                    <h3 class="text-sm font-black">Incident Resolution &amp; Available Backup Helper</h3>
                    <p class="text-[11px] text-blue-100" x-text="(backupRegionLabel || 'All Regions') + ' • Sorted by fewest pending stops'"></p>
                </div>
                <button type="button" @click="backupModalOpen = false" class="text-blue-200 hover:text-white text-xl leading-none">&times;</button>
            </div>
            <div class="p-5 overflow-y-auto flex-1 space-y-4 text-xs">
                <div x-show="backupError" x-cloak class="p-2.5 bg-rose-50 border border-rose-200 text-rose-700 rounded-lg font-bold" x-text="backupError"></div>
                <div class="p-3 rounded-xl bg-rose-50/60 border border-rose-200 space-y-1">
                    <div class="font-bold text-slate-900" x-text="(activeIncident?.sender_name || 'Field Driver') + (activeIncident?.school_name ? ' • ' + activeIncident.school_name : '')"></div>
                    <p class="text-[11px] text-slate-700 whitespace-pre-line" x-text="activeIncident?.message"></p>
                </div>
                <div>
                    <div class="flex items-center justify-between mb-2">
                        <span class="font-black uppercase tracking-wider text-[10px] text-slate-600">
                            Available / Light-Load Backup Drivers (<span x-text="backupRegionLabel"></span>)
                        </span>
                        <button type="button" x-show="selectedBackupDriverId" @click="selectedBackupDriverId = ''"
                                class="text-[10px] font-bold text-slate-500 hover:text-rose-600">Clear Selection</button>
                    </div>
                    <div x-show="loadingBackups" class="p-4 text-center text-slate-400">Checking live driver workloads...</div>
                    <div x-show="!loadingBackups && backupCandidates.length === 0" class="p-3 rounded-xl bg-slate-50 border border-dashed border-slate-200 text-center text-slate-500">
                        No other active drivers found.
                    </div>
                    <div x-show="!loadingBackups && backupCandidates.length > 0" class="space-y-1.5 max-h-48 overflow-y-auto">
                        <template x-for="cand in backupCandidates" :key="'msg-bc-' + cand.id">
                            <label class="flex items-center justify-between gap-2 p-2.5 rounded-xl border cursor-pointer transition"
                                   :class="String(selectedBackupDriverId) === String(cand.id)
                                       ? 'bg-emerald-50 border-emerald-400'
                                       : 'bg-white border-slate-200 hover:bg-blue-50/40'">
                                <div class="flex items-center gap-2 min-w-0">
                                    <input type="radio" name="chatBackupDriver" :value="String(cand.id)" x-model="selectedBackupDriverId" class="w-4 h-4 text-emerald-600">
                                    <div class="min-w-0">
                                        <div class="flex items-center gap-1.5">
                                            <span class="font-black text-slate-900" x-text="cand.name"></span>
                                            <span x-show="cand.same_region" class="px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-800 text-[9px] font-black">Same Region</span>
                                        </div>
                                        <div class="text-[10px] text-slate-500 font-mono truncate" x-text="cand.truck_plate || 'Unassigned'"></div>
                                    </div>
                                </div>
                                <div class="flex items-center gap-2 flex-shrink-0">
                                    <span class="font-mono font-black text-slate-800" x-text="(cand.pending_stops || 0) + ' pending'"></span>
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-black border"
                                          :class="workloadBadgeClass(cand.workload_badge)"
                                          x-text="cand.workload_badge"></span>
                                </div>
                            </label>
                        </template>
                    </div>
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Resolution Note</label>
                    <textarea x-model="backupResolutionNote" rows="2" maxlength="500"
                              placeholder="Add dispatch / backup handoff note..."
                              class="w-full px-3 py-2 border border-slate-300 rounded-xl text-xs focus:outline-none focus:ring-2 focus:ring-emerald-500"></textarea>
                </div>
                <div class="pt-2 border-t border-slate-100 flex flex-wrap justify-end gap-2">
                    <button type="button" @click="backupModalOpen = false" class="px-3.5 py-2 bg-slate-100 rounded-lg font-bold text-slate-700">Cancel</button>
                    <button type="button" :disabled="savingBackupResolution" @click="submitBackupResolution('Backup Requested')"
                            class="px-3.5 py-2 bg-amber-500 hover:bg-amber-600 text-white rounded-lg font-black disabled:opacity-60">Request Backup</button>
                    <button type="button" :disabled="savingBackupResolution" @click="submitBackupResolution('Resolved')"
                            class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg font-black disabled:opacity-60">Assign Backup &amp; Mark Resolved</button>
                </div>
            </div>
        </div>
    </div>

</div>

<script>
function operationsChatApp() {
    return {
        authUser: window.__GKE_USER__ || null,
        activeProject: window.__GKE_PROJECT__ || null,
        onlineUsers: [],
        groupChannels: [],
        directChannels: [],
        priorityMessages: [],
        priorityUnreadCount: 0,
        activeChannel: null,
        messages: [],
        loadingMessages: false,
        sidebarSearch: '',
        showNewDmPicker: false,
        draftText: '',
        markUrgent: false,
        sending: false,
        sseConnected: false,
        sseSource: null,
        pollTimer: null,
        heartbeatTimer: null,

        // Quick School/Shipment Reference Tag Picker
        refPickerOpen: false,
        refQuery: '',
        refSchools: [],
        refShipments: [],

        // Backup Driver & Incident Resolution Modal
        backupModalOpen: false,
        activeIncident: null,
        backupRegionLabel: 'All Regions',
        backupCandidates: [],
        loadingBackups: false,
        selectedBackupDriverId: '',
        backupResolutionNote: '',
        savingBackupResolution: false,
        backupError: '',

        get isDriver() {
            const r = String(this.authUser?.role || '').toLowerCase();
            return r.includes('driver');
        },
        workloadBadgeClass(badge) {
            if (badge === 'Available') return 'bg-emerald-100 text-emerald-800 border-emerald-200';
            if (badge === 'Active') return 'bg-blue-100 text-blue-800 border-blue-200';
            if (badge === 'Heavy Load') return 'bg-rose-100 text-rose-800 border-rose-200';
            return 'bg-slate-100 text-slate-700 border-slate-200';
        },
        resolutionStatusClass(st) {
            if (st === 'Resolved') return 'bg-emerald-100 text-emerald-800 border-emerald-300';
            if (st === 'Backup Requested') return 'bg-sky-100 text-sky-900 border-sky-300';
            return 'bg-rose-100 text-rose-800 border-rose-300';
        },
        async openBackupHelper(pm) {
            this.activeIncident = pm;
            this.backupRegionLabel = pm.region || 'All Regions';
            this.selectedBackupDriverId = pm.backup_driver_id ? String(pm.backup_driver_id) : '';
            this.backupResolutionNote = pm.resolution_note || '';
            this.backupCandidates = [];
            this.backupError = '';
            this.backupModalOpen = true;
            this.loadingBackups = true;
            try {
                const res = await fetch(`/api/v1/field-delays/${encodeURIComponent(pm.delay_id)}/backup-candidates`);
                if (res.ok) {
                    const data = await res.json();
                    this.backupCandidates = data.candidates || [];
                    if (data.region) this.backupRegionLabel = data.region;
                    if (!this.selectedBackupDriverId && this.backupCandidates.length > 0 && this.backupCandidates[0].recommended) {
                        this.selectedBackupDriverId = String(this.backupCandidates[0].id);
                    }
                }
            } catch (_) {
            } finally {
                this.loadingBackups = false;
            }
        },
        async submitBackupResolution(targetStatus) {
            if (!this.activeIncident?.delay_id) return;
            this.savingBackupResolution = true;
            this.backupError = '';
            try {
                const res = await fetch(`/api/v1/field-delays/${encodeURIComponent(this.activeIncident.delay_id)}/resolve`, {
                    method: 'PATCH',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        resolution_status: targetStatus,
                        backup_driver_id: this.selectedBackupDriverId ? Number(this.selectedBackupDriverId) : null,
                        resolution_note: this.backupResolutionNote
                    })
                });
                const data = await res.json();
                if (!res.ok) {
                    this.backupError = data.error || 'Failed to update incident status.';
                    return;
                }
                this.backupModalOpen = false;
                this.activeIncident = null;
                await this.loadBootstrap(false);
                if (this.activeChannel) await this.pollActiveMessages();
                window.gkeNotify?.(targetStatus === 'Resolved' ? 'Incident resolved & chat notified.' : 'Backup requested & chat notified.', 'success');
            } catch (err) {
                this.backupError = err?.message || 'Network error.';
            } finally {
                this.savingBackupResolution = false;
            }
        },

        get onlineUsersOnly() {
            return this.onlineUsers.filter(u => u.is_online);
        },
        get peerDirectory() {
            const q = this.sidebarSearch.toLowerCase().trim();
            return this.onlineUsers.filter(u => {
                if (Number(u.id) === Number(this.authUser?.id)) return false;
                if (!q) return true;
                return (u.name || '').toLowerCase().includes(q)
                    || (u.role_badge || '').toLowerCase().includes(q)
                    || (u.assigned_region || '').toLowerCase().includes(q);
            });
        },
        get filteredGroupChannels() {
            const q = this.sidebarSearch.toLowerCase().trim();
            if (!q) return this.groupChannels;
            return this.groupChannels.filter(c =>
                (c.name || '').toLowerCase().includes(q) || (c.region || '').toLowerCase().includes(q)
            );
        },
        get filteredDirectChannels() {
            const q = this.sidebarSearch.toLowerCase().trim();
            if (!q) return this.directChannels;
            return this.directChannels.filter(c =>
                (c.peer_name || '').toLowerCase().includes(q) || (c.peer_role_badge || '').toLowerCase().includes(q)
            );
        },

        initials(name) {
            const parts = String(name || 'U').trim().split(/\s+/);
            return ((parts[0]?.[0] || '') + (parts[1]?.[0] || '')).toUpperCase() || 'U';
        },
        firstName(name) {
            return String(name || 'User').trim().split(/\s+/)[0];
        },
        avatarColorClass(role) {
            const r = String(role || '').toLowerCase();
            if (r.includes('super admin')) return 'bg-royal-700';
            if (r.includes('coordinator')) return 'bg-indigo-600';
            if (r.includes('warehouse')) return 'bg-amber-600';
            if (r.includes('driver')) return 'bg-emerald-600';
            return 'bg-slate-600';
        },
        roleBadgeClass(role) {
            const r = String(role || '').toLowerCase();
            if (r.includes('super admin')) return 'bg-royal-100 text-royal-800';
            if (r.includes('coordinator')) return 'bg-indigo-100 text-indigo-800';
            if (r.includes('warehouse')) return 'bg-amber-100 text-amber-900';
            if (r.includes('driver')) return 'bg-emerald-100 text-emerald-800';
            return 'bg-slate-200 text-slate-700';
        },
        shortTime(iso) {
            if (!iso) return '';
            const d = new Date(iso);
            if (Number.isNaN(d.getTime())) return String(iso).slice(11, 16);
            return d.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
        },
        formatTimestamp(iso) {
            if (!iso) return '';
            const d = new Date(iso);
            if (Number.isNaN(d.getTime())) return String(iso);
            return d.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
        },
        esc(str) {
            return String(str ?? '')
                .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
        },
        renderMessageHtml(text, isOwn) {
            let html = this.esc(text);
            const schoolCls = isOwn
                ? 'inline-flex items-center px-1.5 py-0.5 rounded bg-white/20 text-white font-bold underline'
                : 'inline-flex items-center px-1.5 py-0.5 rounded bg-royal-50 text-royal-800 border border-royal-200 font-bold hover:bg-royal-100';
            const shipCls = isOwn
                ? 'inline-flex items-center px-1.5 py-0.5 rounded bg-emerald-400/25 text-emerald-100 font-bold underline'
                : 'inline-flex items-center px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-800 border border-emerald-200 font-bold hover:bg-emerald-100';

            html = html.replace(/\[School #([A-Za-z0-9-]+):([^\]]+)\]/g, (_, sid, sname) =>
                `<a href="/schools?q=${encodeURIComponent(sid)}" class="${schoolCls}">🏫 #${sid}: ${sname.trim()}</a>`
            );
            html = html.replace(/\[Shipment ([A-Za-z0-9-]+):([^\]]+)\]/g, (_, trk, meta) =>
                `<a href="/shipments" class="${shipCls}">🚚 ${trk}: ${meta.trim()}</a>`
            );
            return html;
        },

        async init() {
            await this.sendHeartbeat();
            await this.loadBootstrap(true);
            this.connectSse();

            // 3-second real-time poll for messages & channel list
            this.pollTimer = setInterval(async () => {
                await this.loadBootstrap(false);
                if (this.activeChannel) {
                    await this.pollActiveMessages();
                }
            }, 3000);

            // 20-second online presence heartbeat
            this.heartbeatTimer = setInterval(() => this.sendHeartbeat(), 20000);
            this.$nextTick(() => lucide.createIcons());
        },

        async sendHeartbeat() {
            try {
                await fetch('/api/chat/heartbeat', { method: 'POST' });
            } catch (_) {}
        },

        connectSse() {
            if (typeof EventSource === 'undefined') return;
            try {
                this.sseSource = new EventSource('/api/chat/stream');
                this.sseSource.addEventListener('connected', () => { this.sseConnected = true; });
                this.sseSource.addEventListener('message', (ev) => {
                    try {
                        const data = JSON.parse(ev.data);
                        if (this.activeChannel && Number(data.channel_id) === Number(this.activeChannel.id)) {
                            if (!this.messages.some(m => Number(m.id) === Number(data.message?.id))) {
                                this.messages.push(data.message);
                                this.scrollBottom();
                                fetch(`/api/chat/channels/${this.activeChannel.id}/read`, { method: 'POST' }).catch(() => {});
                            }
                        }
                        this.loadBootstrap(false);
                    } catch (_) {}
                });
                this.sseSource.onerror = () => { this.sseConnected = false; };
            } catch (_) {}
        },

        isPriorityText(text) {
            const low = String(text || '').toLowerCase();
            return low.includes('field delay advisory')
                || /\[(urgent|important|priority)\]/i.test(low)
                || /\b(sos|roadblock|landslide|impassable|emergency|accident|typhoon|flood|flooded|breakdown|flagged|rejected|re-take|retake)\b/i.test(low);
        },
        async openPriorityMessage(pm) {
            if (pm.channel_id) {
                const all = [...this.groupChannels, ...this.directChannels];
                const found = all.find(c => Number(c.id) === Number(pm.channel_id));
                if (found) {
                    await this.selectChannel(found);
                    await this.loadBootstrap(false);
                    return;
                }
            }
            if (pm.link) {
                window.location.href = pm.link;
            }
        },
        async loadBootstrap(selectInitial = false) {
            try {
                const res = await fetch('/api/chat/channels');
                if (!res.ok) return;
                const data = await res.json();
                if (data.project) this.activeProject = data.project;
                this.onlineUsers = data.online_users || [];
                this.groupChannels = data.group_channels || [];
                this.directChannels = data.direct_channels || [];
                this.priorityMessages = data.priority_messages || [];
                this.priorityUnreadCount = Number(data.priority_unread_count || 0);

                if (selectInitial && !this.activeChannel) {
                    const urlP = new URLSearchParams(window.location.search);
                    const reqChanId = Number(urlP.get('channel') || 0);
                    const all = [...this.groupChannels, ...this.directChannels];
                    const initial = (reqChanId && all.find(c => Number(c.id) === reqChanId)) || this.groupChannels[0] || this.directChannels[0] || null;
                    if (initial) {
                        await this.selectChannel(initial);
                    }
                } else if (this.activeChannel) {
                    const all = [...this.groupChannels, ...this.directChannels];
                    const refreshed = all.find(c => Number(c.id) === Number(this.activeChannel.id));
                    if (refreshed) this.activeChannel = refreshed;
                }
                this.$nextTick(() => lucide.createIcons());
            } catch (_) {}
        },

        async selectChannel(ch) {
            this.activeChannel = ch;
            this.loadingMessages = true;
            this.messages = [];
            try {
                const res = await fetch(`/api/chat/channels/${ch.id}/messages`);
                if (res.ok) {
                    const data = await res.json();
                    this.messages = data.messages || [];
                    ch.unread_count = 0;
                    this.scrollBottom();
                }
            } finally {
                this.loadingMessages = false;
                this.$nextTick(() => {
                    lucide.createIcons();
                    this.$refs.composerInput?.focus();
                });
            }
        },

        async pollActiveMessages() {
            if (!this.activeChannel) return;
            const lastId = this.messages.length > 0 ? this.messages[this.messages.length - 1].id : 0;
            const res = await fetch(`/api/chat/channels/${this.activeChannel.id}/messages?after_id=${lastId}`);
            if (!res.ok) return;
            const data = await res.json();
            const incoming = data.messages || [];
            if (incoming.length > 0) {
                for (const m of incoming) {
                    if (!this.messages.some(x => Number(x.id) === Number(m.id))) {
                        this.messages.push(m);
                    }
                }
                this.scrollBottom();
            }
        },

        async startDirectMessage(peerUserId) {
            const res = await fetch('/api/chat/direct', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ peer_user_id: Number(peerUserId) })
            });
            if (!res.ok) return;
            const data = await res.json();
            await this.loadBootstrap(false);
            const found = this.directChannels.find(c => Number(c.id) === Number(data.channel.id)) || data.channel;
            await this.selectChannel(found);
        },

        async sendMessage() {
            const rawText = this.draftText.trim();
            if (!rawText || !this.activeChannel || this.sending) return;
            const text = this.markUrgent && !/^\[urgent\]/i.test(rawText) ? `[URGENT] ${rawText}` : rawText;
            this.sending = true;
            this.draftText = '';
            this.markUrgent = false;
            try {
                const res = await fetch(`/api/chat/channels/${this.activeChannel.id}/messages`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ message: text })
                });
                if (res.ok) {
                    const data = await res.json();
                    if (data.message && !this.messages.some(m => Number(m.id) === Number(data.message.id))) {
                        this.messages.push(data.message);
                    }
                    this.scrollBottom();
                    await this.loadBootstrap(false);
                }
            } finally {
                this.sending = false;
                this.$nextTick(() => this.$refs.composerInput?.focus());
            }
        },

        async toggleRefPicker() {
            this.refPickerOpen = !this.refPickerOpen;
            if (this.refPickerOpen) {
                await this.searchReferences();
                this.$nextTick(() => lucide.createIcons());
            }
        },
        async searchReferences() {
            const res = await fetch('/api/chat/references?q=' + encodeURIComponent(this.refQuery));
            if (res.ok) {
                const data = await res.json();
                this.refSchools = data.schools || [];
                this.refShipments = data.shipments || [];
            }
        },
        insertReference(tag) {
            this.draftText = (this.draftText ? this.draftText + ' ' : '') + tag + ' ';
            this.refPickerOpen = false;
            this.$nextTick(() => this.$refs.composerInput?.focus());
        },

        scrollBottom() {
            this.$nextTick(() => {
                const el = document.getElementById('messengerFeed');
                if (el) el.scrollTop = el.scrollHeight;
            });
        }
    };
}
</script>
@endsection

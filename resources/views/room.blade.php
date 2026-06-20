@extends('layouts.app')

@section('title', '部屋 '.$room->code.' ｜ お絵描き当てっこ')

@section('body')
@php
$config = [
    'code' => $room->code,
    'playerId' => $player?->id,
    'turnSeconds' => $turnSeconds,
    'csrf' => csrf_token(),
    'initialState' => $state,
    'routes' => [
        'word' => route('room.word', $room->code),
        'draw' => route('room.draw', $room->code),
        'guess' => route('room.guess', $room->code),
        'start' => route('room.start', $room->code),
        'timeout' => route('room.timeout', $room->code),
        'restart' => route('room.restart', $room->code),
    ],
];
@endphp
<div x-data="room(@js($config))" x-cloak class="min-h-full">
    <header class="bg-white ring-1 ring-slate-200 px-4 py-3 flex items-center justify-between">
        <a href="{{ route('home.index') }}" class="font-black text-lg">🎨 お絵描き当てっこ</a>
        <div class="flex items-center gap-4 text-sm">
            <div>あいことば
                <span class="font-mono font-bold text-indigo-600 text-lg tracking-[0.3em]">{{ $room->code }}</span>
            </div>
            <div x-show="playing">ラウンド <span x-text="state.round"></span>/<span x-text="state.total_rounds"></span></div>
            <span x-show="connected" class="text-emerald-500 text-xs">● 接続中</span>
        </div>
    </header>

    <main class="max-w-6xl mx-auto p-4 grid lg:grid-cols-[1fr_320px] gap-4">
        <section class="space-y-3">
            <div class="bg-white rounded-2xl ring-1 ring-slate-200 p-4">
                <template x-if="waiting">
                    <div class="flex items-center justify-between gap-3">
                        <p class="text-slate-600">プレイヤーを待っています。2人以上集まったらホストが開始できます。</p>
                        <button x-show="isHost" @click="startGame()" :disabled="state.players.length < 2"
                                class="shrink-0 rounded-xl bg-indigo-600 hover:bg-indigo-700 disabled:bg-slate-300 text-white font-bold px-5 py-2 transition">
                            ゲーム開始
                        </button>
                    </div>
                </template>
                <template x-if="playing">
                    <div>
                        <div class="flex items-center justify-between gap-3">
                            <div class="min-w-0">
                                <template x-if="isDrawer">
                                    <p class="text-lg truncate">お題：<span class="font-black text-indigo-600" x-text="word"></span>
                                        <span class="text-slate-400 text-sm">✏️ あなたが描く番！</span></p>
                                </template>
                                <template x-if="!isDrawer">
                                    <p class="text-lg truncate">
                                        <span class="font-black tracking-[0.3em]" x-text="state.masked_word"></span>
                                        <span class="text-slate-400 text-sm">（<span x-text="state.word_length"></span>文字）·
                                            <span x-text="drawerName"></span> が描いてます</span>
                                    </p>
                                </template>
                            </div>
                            <div class="text-2xl font-black tabular-nums shrink-0"
                                 :class="timeLeft <= 10 ? 'text-rose-500' : 'text-slate-700'" x-text="prettyTime()"></div>
                        </div>
                        <div class="mt-2 h-2 bg-slate-200 rounded-full overflow-hidden">
                            <div class="h-full bg-indigo-500 transition-all duration-200"
                                 :style="`width:${Math.max(0, timeLeft / turnSeconds * 100)}%`"></div>
                        </div>
                    </div>
                </template>
                <template x-if="finished">
                    <div class="flex items-center justify-between gap-3">
                        <p class="text-lg font-bold">🏆 ゲーム終了！優勝：<span x-text="sortedPlayers[0]?.name"></span>
                            （<span x-text="sortedPlayers[0]?.score"></span>点）</p>
                        <button x-show="isHost" @click="restart()"
                                class="shrink-0 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold px-5 py-2 transition">
                            もう一回
                        </button>
                    </div>
                </template>
            </div>

            <div class="bg-white rounded-2xl ring-1 ring-slate-200 p-3">
                <canvas x-ref="canvas"
                        class="w-full rounded-xl border border-slate-200 bg-white aspect-[800/560] select-none"
                        :class="(isDrawer && playing) ? 'cursor-crosshair' : 'cursor-default'"
                        @pointerdown="startStroke($event)" @pointermove="moveStroke($event)"
                        @pointerup="endStroke()" @pointerleave="endStroke()"></canvas>

                <div x-show="isDrawer && playing" class="mt-3 flex flex-wrap items-center gap-3">
                    <div class="flex gap-1.5">
                        <template x-for="c in palette" :key="c">
                            <button type="button" @click="color = c" :style="`background:${c}`"
                                    class="w-7 h-7 rounded-full ring-2 transition"
                                    :class="color === c ? 'ring-slate-800 scale-110' : 'ring-slate-200'"></button>
                        </template>
                    </div>
                    <div class="flex items-center gap-1">
                        <template x-for="b in brushes" :key="b">
                            <button type="button" @click="brush = b"
                                    class="w-9 h-9 rounded-lg flex items-center justify-center transition"
                                    :class="brush === b ? 'bg-slate-800 text-white' : 'bg-slate-100 text-slate-500'">
                                <span class="rounded-full bg-current block" :style="`width:${b}px;height:${b}px`"></span>
                            </button>
                        </template>
                    </div>
                    <button type="button" @click="clearBoard()"
                            class="ml-auto rounded-lg bg-rose-100 hover:bg-rose-200 text-rose-600 font-bold px-3 py-2 text-sm transition">
                        ぜんぶ消す
                    </button>
                </div>
            </div>
        </section>

        <aside class="space-y-3">
            <div class="bg-white rounded-2xl ring-1 ring-slate-200 p-3">
                <h3 class="text-sm font-bold text-slate-500 mb-2 px-1">プレイヤー（<span x-text="state.players.length"></span>）</h3>
                <ul class="space-y-1">
                    <template x-for="(p, i) in sortedPlayers" :key="p.id">
                        <li class="flex items-center gap-2 px-2 py-1.5 rounded-lg" :class="p.id === me ? 'bg-indigo-50' : ''">
                            <span class="w-5 text-center text-xs font-bold text-slate-400" x-text="i + 1"></span>
                            <span class="flex-1 font-medium truncate" x-text="p.name"></span>
                            <span x-show="p.is_host" title="ホスト">👑</span>
                            <span x-show="p.is_drawer" title="出題者">✏️</span>
                            <span x-show="p.has_guessed" title="正解" class="text-emerald-500 font-bold">✓</span>
                            <span class="font-mono font-bold tabular-nums w-10 text-right" x-text="p.score"></span>
                        </li>
                    </template>
                </ul>
            </div>

            <div class="bg-white rounded-2xl ring-1 ring-slate-200 flex flex-col h-[360px]">
                <div x-ref="chat" class="chat-scroll flex-1 overflow-y-auto p-3 space-y-1 text-sm">
                    <template x-for="(m, i) in messages" :key="i">
                        <div>
                            <template x-if="m.kind === 'chat'">
                                <p><span class="font-bold text-slate-700" x-text="m.name"></span><span class="text-slate-400">：</span><span x-text="m.text"></span></p>
                            </template>
                            <template x-if="m.kind !== 'chat'">
                                <p class="text-center text-xs py-0.5"
                                   :class="{
                                       'text-emerald-600 font-bold': m.kind === 'correct',
                                       'text-amber-600': m.kind === 'reveal',
                                       'text-indigo-600 font-bold': m.kind === 'win',
                                       'text-slate-400': m.kind === 'system'
                                   }" x-text="m.text"></p>
                            </template>
                        </div>
                    </template>
                </div>
                <form @submit.prevent="sendChat()" class="p-2 border-t border-slate-100 flex gap-2">
                    <input x-model="chatInput" maxlength="120"
                           :disabled="!amMember || (playing && (isDrawer || meGuessed))"
                           :placeholder="!amMember ? '参加すると入力できます' : (playing && !isDrawer && !meGuessed ? '答えを入力…' : 'メッセージ…')"
                           class="flex-1 rounded-lg border border-slate-300 px-3 py-2 text-sm disabled:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-indigo-300">
                    <button :disabled="!amMember || (playing && (isDrawer || meGuessed))"
                            class="rounded-lg bg-indigo-600 hover:bg-indigo-700 disabled:bg-slate-300 text-white font-bold px-4 text-sm transition">送信</button>
                </form>
            </div>
        </aside>
    </main>

    <div x-show="!amMember" x-cloak class="fixed inset-0 bg-slate-900/50 flex items-center justify-center p-6">
        <form method="POST" action="{{ route('home.join') }}" class="bg-white rounded-2xl p-6 w-full max-w-sm space-y-4">
            @csrf
            <input type="hidden" name="code" value="{{ $room->code }}">
            <h2 class="text-lg font-bold">この部屋に参加</h2>
            <p class="text-sm text-slate-500">あいことば <span class="font-mono font-bold tracking-widest">{{ $room->code }}</span> の部屋に入ります。</p>
            <input name="name" maxlength="30" required placeholder="あなたの名前"
                   class="w-full rounded-xl border border-slate-300 px-4 py-3 focus:outline-none focus:ring-2 focus:ring-indigo-400">
            <button class="w-full rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold py-3 transition">参加する</button>
        </form>
    </div>
</div>
@endsection

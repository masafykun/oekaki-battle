@extends('layouts.app')

@section('title', 'お絵描き当てっこ ｜ oekaki.1qaz.jp')

@section('body')
<div class="min-h-full flex flex-col items-center justify-center p-6">
    <div class="text-center mb-10">
        <h1 class="text-4xl sm:text-5xl font-black text-slate-800">🎨 お絵描き当てっこ</h1>
        <p class="text-slate-500 mt-3">お題を描いて、みんなで当てる。リアルタイム対戦お絵描きゲーム。</p>
    </div>

    <div class="grid sm:grid-cols-2 gap-6 w-full max-w-3xl">
        <form method="POST" action="{{ route('home.create') }}"
              class="bg-white rounded-2xl shadow-sm ring-1 ring-slate-200 p-6 space-y-4">
            @csrf
            <h2 class="text-lg font-bold flex items-center gap-2">🚪 部屋をつくる</h2>
            <input name="name" value="{{ old('name') }}" maxlength="30" required
                   placeholder="あなたの名前"
                   class="w-full rounded-xl border border-slate-300 px-4 py-3 focus:outline-none focus:ring-2 focus:ring-indigo-400">
            @error('name')<p class="text-rose-500 text-sm">{{ $message }}</p>@enderror
            <button class="w-full rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-bold py-3 transition">
                新しい部屋をつくる
            </button>
        </form>

        <form method="POST" action="{{ route('home.join') }}"
              class="bg-white rounded-2xl shadow-sm ring-1 ring-slate-200 p-6 space-y-4">
            @csrf
            <h2 class="text-lg font-bold flex items-center gap-2">🤝 部屋に入る</h2>
            <input name="name" value="{{ old('name') }}" maxlength="30" required
                   placeholder="あなたの名前"
                   class="w-full rounded-xl border border-slate-300 px-4 py-3 focus:outline-none focus:ring-2 focus:ring-indigo-400">
            <input name="code" value="{{ old('code') }}" maxlength="5" required
                   placeholder="あいことば（5文字）"
                   class="w-full rounded-xl border border-slate-300 px-4 py-3 uppercase tracking-[0.4em] font-mono text-center focus:outline-none focus:ring-2 focus:ring-indigo-400">
            @error('code')<p class="text-rose-500 text-sm">{{ $message }}</p>@enderror
            <button class="w-full rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold py-3 transition">
                入室する
            </button>
        </form>
    </div>

    <p class="text-xs text-slate-400 mt-10">Laravel {{ app()->version() }} + Reverb（WebSocket） · made by masafy</p>
</div>
@endsection

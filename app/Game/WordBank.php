<?php

namespace App\Game;

/** お絵描き当てっこのお題（描きやすい日本語の名詞）。 */
class WordBank
{
    public const WORDS = [
        'ねこ', 'いぬ', 'りんご', 'バナナ', 'すいか', 'いちご', 'にんじん',
        'たいよう', 'つき', 'ほし', 'にじ', 'くも', 'かさ', 'ゆきだるま',
        'いえ', 'くるま', 'でんしゃ', 'ひこうき', 'ロケット', 'ふね', 'じてんしゃ',
        'はな', 'き', 'さかな', 'とり', 'ちょうちょ', 'かめ', 'ぞう', 'きりん',
        'とけい', 'くつ', 'ぼうし', 'めがね', 'かばん', 'ピアノ', 'ギター',
        'カメラ', 'けいたい', 'ほん', 'えんぴつ', 'はさみ', 'コップ', 'ケーキ',
        'おにぎり', 'ラーメン', 'すし', 'プリン', 'ふじさん', 'パンダ', 'ペンギン',
        'こうもり', 'おばけ', 'ロボット', 'たこ', 'かに', 'スイカわり',
    ];

    public static function random(): string
    {
        return self::WORDS[array_rand(self::WORDS)];
    }

    /** @return string[] drawer chooses one of these */
    public static function choices(int $count = 3): array
    {
        $words = self::WORDS;
        shuffle($words);

        return array_slice($words, 0, $count);
    }
}

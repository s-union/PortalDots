<?php

declare(strict_types=1);

namespace App\Support;

/**
 * 画面全体（#v2-app）は、ブラウザー上で Vue のテンプレートとしてコンパイルされる。
 * そのため、利用者が入力した文字列に `{{ … }}` が含まれていると、Vue の式として実行されてしまう。
 *
 * これを防ぐため、HTML レスポンスのテキスト部分（`<textarea>`・`<title>` の中身を含む）にある `{{` を
 * すべてゼロ幅スペースで区切って無害化し、Blade テンプレートに `@{{ … }}` と書かれた箇所（開発者が書いた
 * Vue の式）だけを `{{` に戻す。開発者が書いた箇所は、Blade のコンパイル時にリクエストごとの目印へ
 * 置き換えておく。開始タグの属性値（`v-bind` や `value` など）や `<script>`・`<style>` の中身は
 * Vue の `{{ … }}` として展開されないため、そのまま通す
 */
final class VueTemplateGuard
{
    // UTF-8 のゼロ幅スペース（U+200B）
    private const ZERO_WIDTH_SPACE = "\xE2\x80\x8B";

    /**
     * HTML 内のコメント・RAWTEXT（script/style）・RCDATA（textarea/title）・開始タグを切り出す正規表現。
     * 不正な UTF-8 を含んでいても処理できるよう、バイト単位で扱う（u 修飾子は使わない）
     */
    private const HTML_TOKEN_PATTERN =
        '/'
        . '<!--(?:>|->|[^-]*+(?:-(?!-!?>)[^-]*+)*+(?:--!?>|\z))'
        . '|(?<raw><(?<raw_tag>script|style)(?=[\s\/>])(?:[^<>"\']++|"[^"]*+"|\'[^\']*+\')*+>'
        . '[^<]*+(?:<(?!\/\k<raw_tag>[\t\n\f\r ]*+>)[^<]*+)*+'
        . '<\/\k<raw_tag>[\t\n\f\r ]*+>)'
        . '|(?<rcdata_open><(?<rcdata_tag>textarea|title)(?=[\s\/>])(?:[^<>"\']++|"[^"]*+"|\'[^\']*+\')*+>)'
        . '(?<rcdata_body>[^<]*+(?:<(?!\/\k<rcdata_tag>[\t\n\f\r ]*+>)[^<]*+)*+)'
        . '(?<rcdata_close><\/\k<rcdata_tag>[\t\n\f\r ]*+>|\z)'
        . '|<[A-Za-z][A-Za-z0-9:-]*+(?=[\s\/>])(?:[^<>"\']++|"[^"]*+"|\'[^\']*+\')*+>'
        . '/is';

    /**
     * 開発者が書いた `{{` の目印。推測されないよう、リクエストごとに作り直す
     */
    private static ?string $marker = null;

    public static function begin(): void
    {
        self::$marker = "\x1F" . bin2hex(random_bytes(16)) . "\x1F";
    }

    public static function end(): void
    {
        self::$marker = null;
    }

    /**
     * Blade の `@{{` から呼ばれる。HTML を保護していないとき（コマンドやキューからのメール生成など）は、
     * そのまま `{{` を返す（リクエスト中の同期メール送信は VueTemplateGuardServiceProvider で対象外にしている）
     */
    public static function openingDelimiter(): string
    {
        return self::$marker ?? '{{';
    }

    /**
     * HTML のテキスト部分にある `{{` を無害化してから、開発者が書いた箇所だけを `{{` に戻す。
     * 開始タグの属性値や `<script>`・`<style>` の中身は Vue の `{{ … }}` として展開されないため変更しない
     */
    public static function protect(string $html): string
    {
        if (!str_contains($html, '{{') && (self::$marker === null || !str_contains($html, self::$marker))) {
            return $html;
        }

        if (
            preg_match_all(
                self::HTML_TOKEN_PATTERN,
                $html,
                $matches,
                PREG_SET_ORDER | PREG_OFFSET_CAPTURE
            ) === false
        ) {
            return self::protectText($html);
        }

        $offset = 0;
        $length = strlen($html);
        $result = '';

        foreach ($matches as $match) {
            $token = $match[0][0];
            $pos = $match[0][1];

            if ($pos > $offset) {
                $result .= self::protectText(substr($html, $offset, $pos - $offset));
            }

            if (str_starts_with($token, '<!--')) {
                // コメント内も安全側に倒して無害化する
                $result .= self::protectText($token);
            } elseif (isset($match['rcdata_open']) && $match['rcdata_open'][1] !== -1) {
                // <textarea> / <title> の中身は RCDATA のため、中にタグ風の文字列があっても丸ごと無害化する
                $result .= self::restoreMarker($match['rcdata_open'][0])
                    . self::protectText($match['rcdata_body'][0])
                    . self::restoreMarker($match['rcdata_close'][0]);
            } else {
                $result .= self::restoreMarker($token);
            }

            $offset = $pos + strlen($token);
        }

        if ($offset < $length) {
            $result .= self::protectText(substr($html, $offset));
        }

        return $result;
    }

    /**
     * 画面のフォーム（`<textarea>` など）から送り返された値を、無害化する前の文字列に戻す
     */
    public static function restoreInput(string $value): string
    {
        if (!str_contains($value, self::ZERO_WIDTH_SPACE)) {
            return $value;
        }

        return preg_replace('/\{' . self::ZERO_WIDTH_SPACE . '(?=\{)/', '{', $value) ?? $value;
    }

    private static function protectText(string $text): string
    {
        // 不正な UTF-8 を含んでいても処理できるよう、バイト単位で置き換える（u 修飾子は使わない）
        $lookahead = self::$marker === null ? '\{' : '\{|' . preg_quote(self::$marker, '/');
        $text = preg_replace('/\{(?=' . $lookahead . ')/', '{' . self::ZERO_WIDTH_SPACE, $text) ?? $text;

        return self::restoreMarker($text);
    }

    private static function restoreMarker(string $text): string
    {
        if (self::$marker === null) {
            return $text;
        }

        return str_replace(self::$marker, '{{', $text);
    }
}

<?php

declare(strict_types=1);

namespace Tests\Unit\Support;

use App\Support\VueTemplateGuard;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class VueTemplateGuardTest extends TestCase
{
    private const ZWSP = "\u{200B}";

    protected function tearDown(): void
    {
        VueTemplateGuard::end();
        parent::tearDown();
    }

    #[Test]
    public function 利用者の入力に含まれる二重波括弧を無害化する()
    {
        VueTemplateGuard::begin();

        $this->assertSame('{' . self::ZWSP . '{ 7*7 }}', VueTemplateGuard::protect('{{ 7*7 }}'));
        $this->assertSame(
            '{' . self::ZWSP . '{' . self::ZWSP . '{ x }}}',
            VueTemplateGuard::protect('{{{ x }}}')
        );
        $this->assertSame('{ a } { b }', VueTemplateGuard::protect('{ a } { b }'));
    }

    #[Test]
    public function 開発者が書いた式だけを元に戻す()
    {
        VueTemplateGuard::begin();
        $open = VueTemplateGuard::openingDelimiter();
        $this->assertNotSame('{{', $open);

        $html = '<p>{{ 利用者 }}</p><td>' . $open . ' row[keyName] }}</td>';

        $this->assertSame(
            '<p>{' . self::ZWSP . '{ 利用者 }}</p><td>{{ row[keyName] }}</td>',
            VueTemplateGuard::protect($html)
        );
    }

    #[Test]
    public function 開発者が書いた式の直前の波括弧も無害化する()
    {
        VueTemplateGuard::begin();
        $open = VueTemplateGuard::openingDelimiter();

        $this->assertSame(
            '{' . self::ZWSP . '{{ row }}',
            VueTemplateGuard::protect('{' . $open . ' row }}')
        );
    }

    #[Test]
    public function 不正なUTF8を含んでいても処理できる()
    {
        VueTemplateGuard::begin();

        $this->assertSame("\xFF{" . self::ZWSP . '{', VueTemplateGuard::protect("\xFF{{"));
    }

    #[Test]
    public function HTMLを保護していないときは二重波括弧をそのまま出力する()
    {
        $this->assertSame('{{', VueTemplateGuard::openingDelimiter());
    }

    #[Test]
    public function 開始タグの属性値やscriptとstyleの中身は変更しない()
    {
        VueTemplateGuard::begin();

        $html = '<input type="text" value="{{ 7*7 }}">'
            . '<question-item v-if="a > 0 && b < 2" v-bind:value="&quot;A{{B&quot;"></question-item>'
            . '<script>const s = "{{"; if (a < b) {}</script>'
            . '<style>.a::before { content: "{{"; }</style>'
            . '<p>{{ 7*7 }}</p>';

        $expected = '<input type="text" value="{{ 7*7 }}">'
            . '<question-item v-if="a > 0 && b < 2" v-bind:value="&quot;A{{B&quot;"></question-item>'
            . '<script>const s = "{{"; if (a < b) {}</script>'
            . '<style>.a::before { content: "{{"; }</style>'
            . '<p>{' . self::ZWSP . '{ 7*7 }}</p>';

        $this->assertSame($expected, VueTemplateGuard::protect($html));
    }

    #[Test]
    public function textareaとtitleの中身はタグ風の文字列を含んでいても無害化する()
    {
        VueTemplateGuard::begin();

        $html = '<title>{{ 1+1 }} — PortalDots</title>'
            . '<textarea placeholder="{{ hint }}">{{ 7*7 }}<a title="{{ 2+2 }}"></textarea>';

        $expected = '<title>{' . self::ZWSP . '{ 1+1 }} — PortalDots</title>'
            . '<textarea placeholder="{{ hint }}">{' . self::ZWSP . '{ 7*7 }}<a title="{'
            . self::ZWSP . '{ 2+2 }}"></textarea>';

        $this->assertSame($expected, VueTemplateGuard::protect($html));
    }

    #[Test]
    public function コメント内に閉じないタグ片があっても後続のテキストを無害化する()
    {
        VueTemplateGuard::begin();

        $html = '<!-- <div class="broken --><p>{{ 7*7 }}</p>';

        $this->assertSame(
            '<!-- <div class="broken --><p>{' . self::ZWSP . '{ 7*7 }}</p>',
            VueTemplateGuard::protect($html)
        );
    }

    #[Test]
    public function 送り返された値を無害化する前の文字列に戻す()
    {
        $this->assertSame('{{ 7*7 }}', VueTemplateGuard::restoreInput('{' . self::ZWSP . '{ 7*7 }}'));
        $this->assertSame(
            '{{{ x }}}',
            VueTemplateGuard::restoreInput('{' . self::ZWSP . '{' . self::ZWSP . '{ x }}}')
        );
        $this->assertSame('a' . self::ZWSP . 'b', VueTemplateGuard::restoreInput('a' . self::ZWSP . 'b'));
    }
}

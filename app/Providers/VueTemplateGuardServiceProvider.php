<?php

declare(strict_types=1);

namespace App\Providers;

use App\Http\Middleware\GuardVueTemplate;
use App\Support\VueTemplateGuard;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;

/**
 * 利用者が入力した `{{ … }}` が、ブラウザー上で Vue の式として実行されないようにする。
 * 詳しくは App\Support\VueTemplateGuard を参照
 *
 * 本家（portaldots/PortalDots）のファイルへの変更を減らすため、必要な設定はこのクラスにまとめている
 */
class VueTemplateGuardServiceProvider extends ServiceProvider
{
    private const COMPILED_DIRECTORY = 'vue-guard';

    public function register(): void
    {
        // `@{{` を目印に置き換える処理を入れる前にコンパイルしたビューが残っていると、Vue の式が動かなくなる。
        // そのため、設定されたコンパイル先（VIEW_COMPILED_PATH を含む）の下の専用のディレクトリを使い、
        // 必ずコンパイルし直す。ディレクトリは初回のコンパイル時に作られる
        $config = $this->app['config'];
        $compiled = rtrim((string) ($config->get('view.compiled') ?: storage_path('framework/views')), '/\\');
        if (basename($compiled) !== self::COMPILED_DIRECTORY) {
            $config->set('view.compiled', $compiled . DIRECTORY_SEPARATOR . self::COMPILED_DIRECTORY);
        }
    }

    public function boot(): void
    {
        // 開発者が `@{{ … }}` と書いた Vue の式だけを、画面上で `{{ … }}` に戻せるよう目印に置き換える。
        // それ以外の `{{`（利用者の入力など）は GuardVueTemplate ミドルウェアが無害化する。
        // メールのテンプレートは Vue を使わないので対象外にする
        Blade::precompiler(function (string $value) {
            $path = str_replace('\\', '/', (string) Blade::getPath());
            if (str_contains($path, '/views/emails/') || str_contains($path, '/views/vendor/')) {
                return $value;
            }

            return preg_replace_callback(
                '/\{\{--.*?--\}\}|@@\{\{|@\{\{/s',
                static function (array $match): string {
                    return $match[0] === '@{{'
                        ? '<?php echo \\' . VueTemplateGuard::class . '::openingDelimiter(); ?>'
                        : $match[0];
                },
                $value
            ) ?? $value;
        });

        // エラー画面も含めるため、web グループの先頭に置く
        $this->app['router']->prependMiddlewareToGroup('web', GuardVueTemplate::class);
    }
}

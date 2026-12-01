<?php

namespace App\Http\Middleware;

use App\Support\VueTemplateGuard;
use Closure;
use Illuminate\Foundation\Http\Middleware\TransformsRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * 利用者が入力した `{{ … }}` が、ブラウザー上で Vue の式として実行されないようにする。
 * 詳しくは App\Support\VueTemplateGuard を参照
 */
class GuardVueTemplate extends TransformsRequest
{
    /**
     * 画面に表示しない（無害化されて送り返されることがない）ため、元に戻さない項目
     *
     * @var array<int, string>
     */
    protected $except = [
        'current_password',
        'password',
        'password_confirmation',
        'new_password',
        'new_password_confirmation',
    ];

    public function handle($request, Closure $next)
    {
        // 画面のフォームから送り返された値を、無害化する前の文字列に戻す
        $this->clean($request);

        VueTemplateGuard::begin();
        try {
            $response = $next($request);

            if ($this->shouldProtect($response)) {
                // setContent は元の内容（View など）も置き換えるため、元に戻しておく
                $original = $response instanceof Response ? $response->original : null;
                $response->setContent(VueTemplateGuard::protect($response->getContent()));
                if ($response instanceof Response) {
                    $response->original = $original;
                }
            }

            return $response;
        } finally {
            VueTemplateGuard::end();
        }
    }

    protected function transform($key, $value)
    {
        if (!is_string($value) || in_array($key, $this->except, true)) {
            return $value;
        }

        return VueTemplateGuard::restoreInput($value);
    }

    private function shouldProtect(mixed $response): bool
    {
        if (
            !$response instanceof SymfonyResponse
            || $response instanceof BinaryFileResponse
            || $response instanceof StreamedResponse
            || $response instanceof JsonResponse
            || $response instanceof RedirectResponse
            || !is_string($response->getContent())
        ) {
            return false;
        }

        $contentType = (string) $response->headers->get('Content-Type', '');

        return $contentType === '' || str_contains(strtolower($contentType), 'text/html');
    }
}

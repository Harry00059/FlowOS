<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\AuthController;
use App\Support\BrandLogo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\ViewErrorBag;
use Inertia\Inertia;
use Inertia\Response;

class LoginPageController
{
    public function __invoke(Request $request): Response|RedirectResponse
    {
        if (Auth::check()) {
            return redirect()->to(AuthController::dashboardPathForRole(Auth::user()->role));
        }

        $error = $this->resolveLoginErrorMessage($request);
        $loginSideLogo = BrandLogo::publicUrlOrNull();
        $loginIntro = $this->resolveLoginIntroUrls();
        $flowchatSwScope = $this->resolveFlowchatServiceWorkerScope();

        return Inertia::render('Auth/Login', [
            'error' => $error,
            'loginSideLogo' => $loginSideLogo,
            'loginIntro' => $loginIntro,
            'flowchatSwScope' => $flowchatSwScope,
            'healthUrl' => route('api.health'),
            'officeTimezone' => config('app.timezone'),
            'passwordRequestUrl' => route('password.request'),
            'oldUsername' => old('username', ''),
        ]);
    }

    private function resolveLoginErrorMessage(Request $request): string
    {
        $bag = $request->session()->get('errors');
        $error = '';
        if ($bag instanceof ViewErrorBag) {
            $error = (string) $bag->first();
        }
        if ($error === '') {
            $error = (string) ($request->session()->get('error') ?? '');
        }
        if ($error === '' && $request->query('reason') === 'timeout') {
            return 'Your session has expired due to inactivity. Please sign in again.';
        }

        return $error;
    }

    /**
     * @return array{webm: string, mp4: string}
     */
    private function resolveLoginIntroUrls(): array
    {
        $web = public_path('assets/media/login-intro.webm');
        $mp4 = public_path('assets/media/login-intro.mp4');
        $webUrl = asset('assets/media/login-intro.webm');
        $mp4Url = asset('assets/media/login-intro.mp4');
        if (is_file($web)) {
            $webUrl .= '?v='.(int) filemtime($web);
        }
        if (is_file($mp4)) {
            $mp4Url .= '?v='.(int) filemtime($mp4);
        }

        return ['webm' => $webUrl, 'mp4' => $mp4Url];
    }

    private function resolveFlowchatServiceWorkerScope(): string
    {
        $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
        $base = dirname(dirname($scriptName));
        if ($base === '/' || $base === '.') {
            return '/flowchat/';
        }

        return rtrim($base, '/').'/flowchat/';
    }
}

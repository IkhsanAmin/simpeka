<?php

namespace App\Http\Controllers;

use App\Models\Pengguna;
use App\Services\SkorsService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    public const CAPTCHA_SESSION_KEY = 'login_captcha';

    private const CAPTCHA_TTL_SECONDS = 300;

    private const CAPTCHA_LENGTH = 6;

    private const CAPTCHA_CHARACTERS = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public function showLogin()
    {
        return view('auth.login', ['captchaId' => (string) Str::uuid()]);
    }

    public function showCaptcha(Request $request, string $captchaId): Response
    {
        abort_unless(Str::isUuid($captchaId), 404);
        $captchaKey = self::CAPTCHA_SESSION_KEY.'.'.$captchaId;
        $captchaPayload = $request->session()->get($captchaKey);

        // A browser may request the same image more than once. Reuse the same
        // code for this ID so the displayed image always matches the session.
        if (
            ! is_array($captchaPayload)
            || ! isset($captchaPayload['code'], $captchaPayload['expires_at'])
            || now()->timestamp > (int) $captchaPayload['expires_at']
        ) {
            $code = '';

            for ($i = 0; $i < self::CAPTCHA_LENGTH; $i++) {
                $code .= self::CAPTCHA_CHARACTERS[random_int(0, strlen(self::CAPTCHA_CHARACTERS) - 1)];
            }

            $captchaPayload = [
                'code' => $code,
                'expires_at' => now()->addSeconds(self::CAPTCHA_TTL_SECONDS)->timestamp,
            ];

            $request->session()->put($captchaKey, $captchaPayload);
        }

        $code = (string) $captchaPayload['code'];

        // Safe diagnostic fingerprint: allows matching image generation to login input without logging the code.
        \Illuminate\Support\Facades\Log::info('CAPTCHA image generated', [
            'captcha_id' => $captchaId,
            'code_fingerprint' => substr(hash('sha256', strtoupper($code)), 0, 16),
        ]);

        $width = 170;
        $height = 52;
        $image = imagecreatetruecolor($width, $height);

        $background = imagecolorallocate($image, 241, 245, 249);
        imagefill($image, 0, 0, $background);

        for ($i = 0; $i < 6; $i++) {
            $lineColor = imagecolorallocate($image, random_int(150, 205), random_int(165, 215), random_int(180, 225));
            imageline(
                $image,
                random_int(0, $width),
                random_int(0, $height),
                random_int(0, $width),
                random_int(0, $height),
                $lineColor
            );
        }

        for ($i = 0; $i < 150; $i++) {
            $dotColor = imagecolorallocate($image, random_int(120, 200), random_int(130, 200), random_int(150, 220));
            imagesetpixel($image, random_int(0, $width - 1), random_int(0, $height - 1), $dotColor);
        }

        $font = 5;
        $characterWidth = imagefontwidth($font);
        $spacing = 8;
        $totalWidth = self::CAPTCHA_LENGTH * $characterWidth + (self::CAPTCHA_LENGTH - 1) * $spacing;
        $startX = (int) (($width - $totalWidth) / 2);

        for ($i = 0; $i < self::CAPTCHA_LENGTH; $i++) {
            $textColor = imagecolorallocate($image, random_int(25, 70), random_int(45, 90), random_int(100, 170));
            $x = $startX + $i * ($characterWidth + $spacing) + random_int(-2, 2);
            $y = random_int(10, 24);
            imagestring($image, $font, $x, $y, $code[$i], $textColor);
        }

        ob_start();
        imagepng($image);
        $imageData = (string) ob_get_clean();
        imagedestroy($image);

        return response($imageData, 200, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
            'Expires' => '0',
        ]);
    }

    public function login(Request $request, SkorsService $skorsService)
    {
        // Fallback agar karyawan bisa login tepat setelah masa skors berakhir,
        // meskipun scheduler server belum berjalan.
        $skorsService->aktifkanSkorsSelesai();

        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'captcha' => ['required', 'string', 'max:10'],
            'captcha_id' => ['required', 'uuid'],
        ], [
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'password.required' => 'Password wajib diisi.',
            'captcha.required' => 'Captcha wajib diisi.',
            'captcha.string' => 'Captcha tidak valid.',
            'captcha.max' => 'Captcha tidak valid.',
            'captcha_id.required' => 'Captcha tidak valid. Silakan muat ulang captcha.',
            'captcha_id.uuid' => 'Captcha tidak valid. Silakan muat ulang captcha.',
        ]);

        $captchaKey = self::CAPTCHA_SESSION_KEY.'.'.$credentials['captcha_id'];
        $captchaPayload = $request->session()->pull($captchaKey);
        $captchaIsValid = $this->captchaMatches($captchaPayload, $credentials['captcha']);

        // Diagnostic metadata only: never write the CAPTCHA code or user input to logs.
        \Illuminate\Support\Facades\Log::info('CAPTCHA login verification', [
            'session_fingerprint' => substr(hash('sha256', $request->session()->getId()), 0, 12),
            'captcha_id' => $credentials['captcha_id'],
            'payload_found' => is_array($captchaPayload),
            'payload_has_required_fields' => is_array($captchaPayload)
                && isset($captchaPayload['code'], $captchaPayload['expires_at']),
            'payload_not_expired' => is_array($captchaPayload)
                && isset($captchaPayload['expires_at'])
                && now()->timestamp <= (int) $captchaPayload['expires_at'],
            'input_length' => strlen(trim($credentials['captcha'])),
            'input_fingerprint' => substr(hash('sha256', strtoupper(trim($credentials['captcha']))), 0, 16),
            'stored_code_fingerprint' => is_array($captchaPayload) && isset($captchaPayload['code'])
                ? substr(hash('sha256', strtoupper((string) $captchaPayload['code'])), 0, 16)
                : null,
            'captcha_matches' => $captchaIsValid,
        ]);

        $key = Str::lower($credentials['email']).'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            $seconds = RateLimiter::availableIn($key);

            return back()
                ->withErrors([
                    'email' => "Terlalu banyak percobaan login. Coba lagi dalam {$seconds} detik.",
                ])
                ->onlyInput('email');
        }

        if (! $captchaIsValid) {
            RateLimiter::hit($key, 60);

            return back()
                ->withErrors([
                    'captcha' => 'Captcha tidak sesuai atau sudah kedaluwarsa. Silakan muat ulang captcha.',
                ])
                ->onlyInput('email');
        }

        $pengguna = Pengguna::where('email', $credentials['email'])->first();

        if (
            ! $pengguna ||
            ! Hash::check($credentials['password'], $pengguna->password)
        ) {
            RateLimiter::hit($key, 60);

            return back()
                ->withErrors([
                    'email' => 'Email atau password tidak sesuai.',
                ])
                ->onlyInput('email');
        }

        if ($pengguna->status_akun !== 'Aktif') {
            return back()
                ->withErrors([
                    'email' => 'Akun Anda nonaktif. Silakan hubungi admin.',
                ])
                ->onlyInput('email');
        }

        if (! in_array($pengguna->role, ['admin', 'karyawan'], true)) {
            return back()
                ->withErrors([
                    'email' => 'Role akun tidak valid. Hubungi administrator.',
                ])
                ->onlyInput('email');
        }

        RateLimiter::clear($key);
        Auth::login($pengguna);
        $request->session()->regenerate();

        return $pengguna->role === 'admin'
            ? redirect()->route('admin.dashboard')
            : redirect()->route('karyawan.dashboard');
    }

    public function logout(Request $request)
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    private function captchaMatches(mixed $payload, string $input): bool
    {
        if (! is_array($payload) || ! isset($payload['code'], $payload['expires_at'])) {
            return false;
        }

        if (now()->timestamp > (int) $payload['expires_at']) {
            return false;
        }

        return hash_equals(
            strtoupper((string) $payload['code']),
            strtoupper(trim($input))
        );
    }
}

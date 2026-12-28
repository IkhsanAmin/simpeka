<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - SIMPEKA</title>

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px;
            background: #f5f7fb;
            font-family: Arial, sans-serif;
            color: #1e293b;
        }

        .login-card {
            width: 100%;
            max-width: 390px;
            padding: 36px 30px;
            background: #fff;
            border: 1px solid #e5eaf2;
            border-radius: 14px;
            box-shadow: 0 8px 30px rgba(15, 23, 42, 0.05);
        }

        .logo {
            color: #2563eb;
            font-size: 25px;
            font-weight: 800;
            letter-spacing: 1px;
        }

        .subtitle {
            margin-top: 5px;
            color: #64748b;
            font-size: 12px;
        }

        h1 {
            margin: 32px 0 8px;
            font-size: 23px;
        }

        .description {
            margin-bottom: 26px;
            color: #64748b;
            font-size: 13px;
            line-height: 1.6;
        }

        label {
            display: block;
            margin: 17px 0 8px;
            font-size: 13px;
            font-weight: 600;
        }

        input {
            width: 100%;
            padding: 12px;
            border: 1px solid #dbe2ec;
            border-radius: 7px;
            outline: none;
            font-size: 14px;
        }

        input:focus {
            border-color: #2563eb;
        }

        .error {
            margin-top: 6px;
            color: #dc2626;
            font-size: 12px;
        }

        .captcha-box {
            display: flex;
            align-items: stretch;
            gap: 8px;
        }

        .captcha-image {
            display: block;
            width: 170px;
            height: 52px;
            border: 1px solid #dbe2ec;
            border-radius: 7px;
            background: #f1f5f9;
        }

        .captcha-refresh {
            flex: 1;
            min-width: 0;
            padding: 8px;
            border: 1px solid #dbe2ec;
            border-radius: 7px;
            background: #f8fafc;
            color: #334155;
            font: inherit;
            font-size: 12px;
            font-weight: 600;
            line-height: 1.3;
            cursor: pointer;
        }

        .captcha-refresh:hover {
            border-color: #93c5fd;
            background: #eff6ff;
            color: #1d4ed8;
        }

        .captcha-refresh:focus-visible {
            outline: 2px solid #2563eb;
            outline-offset: 2px;
        }

        .captcha-input {
            margin-top: 10px;
            text-transform: uppercase;
            letter-spacing: 2px;
        }

        .captcha-input::placeholder {
            letter-spacing: normal;
            text-transform: none;
        }

        .button {
            width: 100%;
            margin-top: 25px;
            padding: 13px;
            border: none;
            border-radius: 7px;
            background: #2563eb;
            color: white;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
        }

        .button:hover {
            background: #1d4ed8;
        }

        .footer {
            margin-top: 25px;
            text-align: center;
            color: #94a3b8;
            font-size: 11px;
        }

        @media (max-width: 480px) {
            html {
                min-height: 100%;
                overflow-y: auto;
                -webkit-text-size-adjust: 100%;
            }

            body {
                display: block;
                min-height: 100vh;
                min-height: 100dvh;
                padding: max(24px, env(safe-area-inset-top)) 16px max(24px, env(safe-area-inset-bottom));
                overflow-x: hidden;
                overflow-y: auto;
                background: #fff;
                -webkit-overflow-scrolling: touch;
            }

            .login-card {
                width: 100%;
                max-width: 390px;
                margin: 0 auto;
                padding: 24px 10px;
                border: none;
                box-shadow: none;
            }

            h1 {
                margin-top: 28px;
                font-size: 22px;
            }

            input {
                min-height: 46px;
                scroll-margin-block: 20px;
            }

            .button {
                min-height: 46px;
            }
        }
    </style>
</head>
<body>
    <main class="login-card">
        <div class="logo">SIMPEKA</div>
        <div class="subtitle">Sistem Informasi Manajemen Presensi Karyawan</div>

        <h1>Selamat datang kembali</h1>
        <p class="description">
            Silakan masuk menggunakan akun yang telah terdaftar
            untuk melanjutkan.
        </p>

        <form method="POST" action="{{ route('login.process') }}">
            @csrf
            <input type="hidden" id="captcha-id" name="captcha_id" value="{{ $captchaId }}">

            <label for="email">Email</label>
            <input
                type="email"
                id="email"
                name="email"
                value="{{ old('email') }}"
                placeholder="Masukkan email"
                autocomplete="username"
                required
            >

            @error('email')
                <div class="error">{{ $message }}</div>
            @enderror

            <label for="password">Password</label>
            <input
                type="password"
                id="password"
                name="password"
                placeholder="Masukkan password"
                autocomplete="current-password"
                required
            >

            @error('password')
                <div class="error">{{ $message }}</div>
            @enderror

            <label for="captcha">Captcha</label>
            <div class="captcha-box">
                <img
                    id="captcha-image"
                    class="captcha-image"
                    src="{{ route('captcha.show', ['captchaId' => $captchaId]) }}"
                    alt="Kode captcha"
                    width="170"
                    height="52"
                >
                <button type="button" id="captcha-refresh" class="captcha-refresh">Muat ulang captcha</button>
            </div>
            <input
                type="text"
                id="captcha"
                name="captcha"
                class="captcha-input"
                placeholder="Masukkan kode captcha"
                autocomplete="off"
                autocapitalize="characters"
                spellcheck="false"
                maxlength="6"
                required
            >

            @error('captcha')
                <div class="error">{{ $message }}</div>
            @enderror

            <button type="submit" class="button">Masuk</button>
        </form>

        <div class="footer">
            &copy; {{ date('Y') }} SIMPEKA
        </div>
    </main>

    <script>
        const captchaImage = document.getElementById('captcha-image');
        const captchaInput = document.getElementById('captcha');
        const captchaRefresh = document.getElementById('captcha-refresh');
        const captchaUrl = @json(url('/captcha'));
        const captchaIdInput = document.getElementById('captcha-id');

        captchaRefresh.addEventListener('click', function () {
            const nextCaptchaId = crypto.randomUUID();
            captchaIdInput.value = nextCaptchaId;
            captchaImage.src = captchaUrl + '/' + encodeURIComponent(nextCaptchaId) + '?t=' + Date.now();
            captchaInput.value = '';
            captchaInput.focus();
        });
    </script>
</body>
</html>

<?php

namespace Tests;

use App\Http\Controllers\AuthController;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

abstract class TestCase extends BaseTestCase
{
    protected function freshCaptchaCode(): array
    {
        $captchaId = (string) Str::uuid();

        $this->get(route('captcha.show', ['captchaId' => $captchaId]))->assertOk();

        return [
            'captcha_id' => $captchaId,
            'captcha' => (string) session(AuthController::CAPTCHA_SESSION_KEY.'.'.$captchaId.'.code'),
        ];
    }

    protected function postLogin(array $data): TestResponse
    {
        return $this->post(route('login.process'), array_merge($data, $this->freshCaptchaCode()));
    }
}

<?php

namespace Tests;

use App\Http\Controllers\AuthController;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Testing\TestResponse;

abstract class TestCase extends BaseTestCase
{
    protected function freshCaptchaCode(): string
    {
        $this->get(route('captcha.show'))->assertOk();

        return (string) session(AuthController::CAPTCHA_SESSION_KEY.'.code');
    }

    protected function postLogin(array $data): TestResponse
    {
        $data['captcha'] = $this->freshCaptchaCode();

        return $this->post(route('login.process'), $data);
    }
}

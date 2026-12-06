<?php

namespace Workbench\App\Docs;

use Illuminate\Http\Request;
use STS\Docent\Contact\Captcha\CaptchaProvider;

/**
 * An offline stand-in for a real captcha, so browser tests can drive the
 * whole path — script load, render, token, server check, reset — without a
 * network. It doubles as an example of a host-supplied provider.
 */
class DemoCaptcha implements CaptchaProvider
{
    public function widget(): array
    {
        return ['script' => url('/demo/captcha.js'), 'global' => 'demoCaptcha', 'site_key' => 'demo'];
    }

    public function verify(string $token, Request $request): bool
    {
        return $token === 'demo-human';
    }
}

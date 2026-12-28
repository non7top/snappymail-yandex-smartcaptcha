<?php

class YandexSmartcaptchaPlugin extends \RainLoop\Plugins\AbstractPlugin
{
	const
		NAME        = 'Yandex SmartCaptcha',
		VERSION     = '0.1.0', // x-release-please-version
		AUTHOR      = 'non7top',
		URL         = 'https://github.com/non7top/snappymail-yandex-smartcaptcha',
		LICENSE     = 'Apache-2.0',
		REQUIRED    = '2.36.0',
		CATEGORY    = 'Security',
		DESCRIPTION = 'Require Yandex SmartCaptcha on every password login.';

	const VERIFY_URL = 'https://smartcaptcha.cloud.yandex.ru/validate';

	public function Init(): void
	{
		$this->addJs('yandex-smartcaptcha.js');
		$this->addHook('json.before-login', 'BeforeLogin');
		$this->addHook('main.content-security-policy', 'ContentSecurityPolicy');
	}

	protected function configMapping(): array
	{
		return array(
			\RainLoop\Plugins\Property::NewInstance('site_key')->SetLabel('Client key')
				->SetAllowedInJs(true)
				->SetDefaultValue(''),
			\RainLoop\Plugins\Property::NewInstance('secret_key')->SetLabel('Server key')
				->SetType(\RainLoop\Enumerations\PluginPropertyType::PASSWORD)
				->SetDefaultValue('')
		);
	}

	public function BeforeLogin(): void
	{
		if (!$this->verify((string) $this->Manager()->Actions()->GetActionParam('SmartCaptchaToken', ''))) {
			throw new \RainLoop\Exceptions\ClientException(\RainLoop\Notifications::AuthError, null,
				'Проверка капчи не пройдена (captcha check failed)');
		}
	}

	/** Anything but a clear "ok" from Yandex rejects the login, an unreachable service included. */
	private function verify(string $token): bool
	{
		$secret = (string) $this->Config()->Get('plugin', 'secret_key', '');
		if ('' === $secret) {
			\SnappyMail\Log::warning('yandex-smartcaptcha', 'no server key is set, rejecting all logins');
			return false;
		}
		if ('' === $token) {
			return false;
		}
		try {
			$http = \SnappyMail\HTTP\Request::factory();
			$response = $http->doRequest('POST', static::VERIFY_URL, array(
				'secret' => $secret,
				'token' => $token,
				'ip' => $this->Manager()->Actions()->Http()->GetClientIp()
			));
			if ($response && 200 === $response->status) {
				$result = \json_decode($response->body, true);
				return 'ok' === ($result['status'] ?? null);
			}
			\SnappyMail\Log::warning('yandex-smartcaptcha', 'validation returned HTTP ' . ($response->status ?? 0));
		} catch (\Throwable $e) {
			\SnappyMail\Log::warning('yandex-smartcaptcha', 'validation failed: ' . $e->getMessage());
		}
		return false;
	}

	public function ContentSecurityPolicy(\SnappyMail\HTTP\CSP $CSP): void
	{
		$CSP->add('script-src', 'https://smartcaptcha.cloud.yandex.ru');
		$CSP->add('frame-src', 'https://smartcaptcha.cloud.yandex.ru');
	}
}

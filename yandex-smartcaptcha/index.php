<?php

class YandexSmartcaptchaPlugin extends \RainLoop\Plugins\AbstractPlugin
{
	const
		NAME        = 'Yandex SmartCaptcha',
		VERSION     = '0.3.0', // x-release-please-version
		AUTHOR      = 'non7top',
		URL         = 'https://github.com/non7top/snappymail-yandex-smartcaptcha',
		LICENSE     = 'Apache-2.0',
		REQUIRED    = '2.36.0',
		CATEGORY    = 'Security',
		DESCRIPTION = 'Require Yandex SmartCaptcha on user and admin password logins.';

	const VERIFY_URL = 'https://smartcaptcha.cloud.yandex.ru/validate';

	public function Init(): void
	{
		$user = $this->isOn('user_login');
		$admin = $this->isOn('admin_login');
		$user && $this->addHook('json.before-login', 'BeforeLogin');
		$admin && $this->addHook('json.before-adminlogin', 'BeforeLogin');
		if (($user || $admin) && $this->hasKeys()) {
			$user && $this->addJs('yandex-smartcaptcha.js');
			$admin && $this->addJs('yandex-smartcaptcha.js', true);
			$this->addHook('main.content-security-policy', 'ContentSecurityPolicy');
		}
	}

	private function isOn(string $name): bool
	{
		return (bool) $this->Config()->Get('plugin', $name, false);
	}

	private function hasKeys(): bool
	{
		return '' !== (string) $this->Config()->Get('plugin', 'site_key', '')
			&& '' !== (string) $this->Config()->Get('plugin', 'secret_key', '');
	}

	protected function configMapping(): array
	{
		return array(
			\RainLoop\Plugins\Property::NewInstance('site_key')->SetLabel('Client key')
				->SetAllowedInJs(true)
				->SetDefaultValue(''),
			\RainLoop\Plugins\Property::NewInstance('secret_key')->SetLabel('Server key')
				->SetType(\RainLoop\Enumerations\PluginPropertyType::PASSWORD)
				->SetDefaultValue(''),
			$this->loginSection('User login', 'user'),
			$this->loginSection('Admin login', 'admin')
		);
	}

	private function loginSection(string $label, string $prefix): \RainLoop\Plugins\PropertyCollection
	{
		$section = new \RainLoop\Plugins\PropertyCollection($label);
		$section[] = \RainLoop\Plugins\Property::NewInstance($prefix . '_login')->SetLabel('Require captcha')
			->SetType(\RainLoop\Enumerations\PluginPropertyType::BOOL)
			->SetDefaultValue(false);
		$section[] = \RainLoop\Plugins\Property::NewInstance($prefix . '_invisible')->SetLabel('Invisible (no checkbox)')
			->SetType(\RainLoop\Enumerations\PluginPropertyType::BOOL)
			->SetAllowedInJs(true)
			->SetDefaultValue(false);
		return $section;
	}

	public function BeforeLogin(): void
	{
		if (!$this->hasKeys()) {
			$error = 'client or server key is not set, logins are NOT protected by captcha';
			\SnappyMail\Log::error('yandex-smartcaptcha', $error);
			// SnappyMail's own log is off by default
			\error_log('yandex-smartcaptcha: ' . $error);
			return;
		}
		if (!$this->verify((string) $this->Manager()->Actions()->GetActionParam('SmartCaptchaToken', ''))) {
			throw new \RainLoop\Exceptions\ClientException(\RainLoop\Notifications::AuthError, null,
				'Проверка капчи не пройдена (captcha check failed)');
		}
	}

	/** Anything but a clear "ok" from Yandex rejects the login, an unreachable service included. */
	private function verify(string $token): bool
	{
		$secret = (string) $this->Config()->Get('plugin', 'secret_key', '');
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

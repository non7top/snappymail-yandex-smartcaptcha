// Runs Yandex SmartCaptcha on login: a checkbox, or invisible with a puzzle only for suspicious visitors.
(rl => {
	if (!rl) {
		return;
	}

	addEventListener('rl-view-model', e => {
		const view = e.detail?.viewModelTemplateID;
		if ('Login' !== view && 'AdminLogin' !== view) {
			return;
		}
		const action = 'Login' === view ? 'sm-user-login' : 'sm-admin-login',
			sitekey = rl.pluginSettingsGet('yandex-smartcaptcha', 'site_key'),
			invisible = !!rl.pluginSettingsGet('yandex-smartcaptcha', 'Login' === view ? 'user_invisible' : 'admin_invisible'),
			form = e.detail.viewModelDom.querySelector('form');
		if (!sitekey || !form) {
			return;
		}

		let widget = null,
			token = '';
		const container = document.createElement('div');
		form.append(container);

		window.onSmartCaptchaLoad = () => {
			widget = window.smartCaptcha.render(container, {
				sitekey,
				invisible,
				hl: (document.documentElement.lang || 'ru').slice(0, 2),
				callback: result => {
					token = result;
					// SnappyMail logs in from the button's click, which must not nest in the first one
					invisible && result && setTimeout(() => form.querySelector('.buttonLogin').click());
				}
			});
		};
		const script = document.createElement('script');
		script.src = 'https://smartcaptcha.cloud.yandex.ru/captcha.js?render=onload&onload=onSmartCaptchaLoad';
		document.head.append(script);

		// invisible: the first submit asks for a token, whose arrival submits again
		addEventListener(action, event => {
			if (invisible && !token && null !== widget) {
				event.preventDefault();
				window.smartCaptcha.execute(widget);
			} else {
				// without a token the server rejects the login and the form says why
				event.detail.set('SmartCaptchaToken', token);
				// a token works once
				token = '';
			}
		});

		addEventListener(action + '-response', event =>
			event.detail.error && null !== widget && window.smartCaptcha.reset(widget));
	});
})(window.rl);

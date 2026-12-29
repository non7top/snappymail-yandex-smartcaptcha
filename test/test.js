const puppeteer = require('/project/node_modules/puppeteer');

const URL = 'http://web:8000/';
const sleep = ms => new Promise(r => setTimeout(r, ms));
let failed = 0;
const check = (name, ok, extra = '') => {
	ok || ++failed;
	console.log(`${ok ? 'PASS' : 'FAIL'} ${name} ${extra}`);
};

// stands in for Yandex's widget script; the token is whatever the test puts in window.token
const WIDGET = `window.smartCaptcha = {
	render: (el, params) => { window.widget = params; return 1; },
	execute: () => { window.runs = (window.runs || 0) + 1; window.token && window.widget.callback(window.token); },
	reset: () => { window.resets = (window.resets || 0) + 1; }
};
window.onSmartCaptchaLoad();`;

async function open(browser, path = '') {
	const context = await browser.createBrowserContext();
	const page = await context.newPage();
	page.on('pageerror', e => console.log('page error:', e.message));
	await page.setRequestInterception(true);
	page.on('request', r => r.url().startsWith('https://smartcaptcha.cloud.yandex.ru/captcha.js')
		? r.respond({ contentType: 'application/javascript', body: WIDGET })
		: r.continue());
	await page.goto(URL + path,{ waitUntil: 'domcontentloaded' });
	await page.waitForSelector('input[type=password]', { visible: true });
	await sleep(1000);
	return page;
}

const loggedIn = page => page.evaluate(() => true === rl.settings.get('Auth'));
const rejected = data => !data.Result && 102 === data.code && /captcha/.test(data.messageAdditional);

async function submit(page, token) {
	await page.evaluate(t => {
		window.token = t;
		document.querySelector('input[name=Email]').value = '';
		document.querySelector('input[type=password]').value = '';
	}, token);
	await page.type('input[name=Email]', 'test@example.test');
	await page.type('input[type=password]', 'pass');
	const response = page.waitForResponse(r => (r.request().postData() || '').includes('"Login"'), { timeout: 20000 });
	await page.keyboard.press('Enter');
	const res = await response;
	const data = await res.json();
	await sleep(1500);
	return data;
}

async function adminSubmit(page, token) {
	await page.evaluate(t => {
		window.token = t;
		document.querySelector('input[name=Login]').value = '';
		document.querySelector('input[type=password]').value = '';
	}, token);
	await page.type('input[name=Login]', 'admin');
	await page.type('input[type=password]', 'adminpass');
	const response = page.waitForResponse(r => (r.request().postData() || '').includes('AdminLogin'), { timeout: 20000 });
	await page.keyboard.press('Enter');
	const data = await (await response).json();
	await sleep(1500);
	return data;
}

(async () => {
	const browser = await puppeteer.launch({ headless: true, args: ['--no-sandbox'] });
	const page = await open(browser);
	const widget = () => page.evaluate(() => 'test-client-key' === window.widget?.sitekey && window.widget.invisible);

	if ('no-keys' === process.argv[2]) {
		check('no widget without keys', !await widget());
		const data = await submit(page, 'good');
		check('login works without captcha', !!data.Result, data.Result ? '' : JSON.stringify(data));
		const admin = await open(browser, '?admin');
		const adminData = await adminSubmit(admin, '');
		check('admin login works without captcha', !!adminData.Result, `(${adminData.code})`);
	} else {
		check('invisible widget set up', await widget());

		let sent = 0;
		page.on('request', r => (r.postData() || '').includes('"Login"') && ++sent);
		await page.evaluate(() => window.token = '');
		await page.type('input[name=Email]', 'test@example.test');
		await page.type('input[type=password]', 'pass');
		await page.keyboard.press('Enter');
		await sleep(2000);
		check('nothing sent until the captcha answers', 0 === sent && 1 === await page.evaluate(() => window.runs));

		for (const [name, token] of [['a wrong token', 'bad'], ['the validation service failing', 'server-down']]) {
			const data = await submit(page, token);
			check(`login rejected with ${name}`, rejected(data) && !await loggedIn(page), `(${data.code})`);
		}
		check('widget reset after each rejection', 2 === await page.evaluate(() => window.resets));
		await page.screenshot({ path: '/shots/rejected.png' });

		// a bot skips the form and writes the action name its own way
		const direct = await page.evaluate(() => rl.fetchJSON('./?/Json/&q[]=/0/', {},
			{ Action: 'lOGIN', Email: 'test@example.test', Password: 'pass' }).then(d => d, e => ({ error: String(e) })));
		check('direct request without a token rejected', rejected(direct), JSON.stringify(direct).slice(0, 120));

		const data = await submit(page, 'good');
		check('login accepted with a good token', !!data.Result, data.Result ? '' : JSON.stringify(data));

		const admin = await open(browser, '?admin');
		check('invisible widget on the admin login', await admin.evaluate(() => true === window.widget?.invisible));
		const bad = await adminSubmit(admin, 'bad');
		check('admin login rejected with a wrong token', rejected(bad), `(${bad.code})`);
		const good = await adminSubmit(admin, 'good');
		check('admin login accepted with a good token', !!good.Result, `(${good.code})`);
	}

	await browser.close();
	process.exit(failed ? 1 : 0);
})();

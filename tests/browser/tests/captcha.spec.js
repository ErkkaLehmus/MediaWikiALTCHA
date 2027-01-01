const { test, expect } = require('@playwright/test');

async function solvedPayload( page, fieldName = 'wpCaptchaWord' ) {
	const input = page.locator(`input[name="${fieldName}"]`);
	await expect.poll( async () => input.inputValue(), { timeout: 30000 } ).not.toBe('');
	return input.inputValue();
}

async function formData( page, selector ) {
	return page.locator(selector).evaluate( form => Object.fromEntries( new FormData(form).entries() ) );
}

test('anonymous edit succeeds and replay is rejected', async ( { page } ) => {
	const errors = [];
	page.on('pageerror', error => errors.push(error.message));

	await page.goto('/index.php?title=Main_Page&action=edit');
	await expect(page.locator('altcha-widget')).toBeVisible();
	const payload = await solvedPayload(page);
	const captchaId = await page.locator('input[name="wpCaptchaId"]').inputValue();
	const data = await formData(page, '#editform');
	data.wpTextbox1 = 'ALTCHA CI edit https://example.com/';
	data.wpCaptchaWord = payload;
	data.wpCaptchaId = captchaId;
	data.wpSave = 'Save changes';

	await page.locator('#wpTextbox1').fill(data.wpTextbox1);
	await page.locator('#wpSave').click();
	await expect(page.locator('body')).toContainText('ALTCHA CI edit', { timeout: 30000 } );

	const replay = await page.request.post('/index.php?title=Main_Page&action=submit', { form: data } );
	expect(replay.status()).toBe(200);
	expect(await replay.text()).toContain('Incorrect or missing CAPTCHA.');
	expect(errors).toEqual([]);
} );

test('account creation completes through AuthManager', async ( { page } ) => {
	const errors = [];
	page.on('pageerror', error => errors.push(error.message));

	await page.goto('/index.php?title=Special:CreateAccount');
	await expect(page.locator('altcha-widget')).toBeVisible();
	const payload = await solvedPayload(page, 'captchaWord');
	const username = `ALTCHACI${Date.now()}`;
	const password = 'ci-only-password-ALTCHA';
	const data = await formData(page, '#userlogin2');
	expect(data.captchaId).toBeTruthy();
	expect(data.captchaWord).toBe(payload);

	await page.locator('input[name="wpName"]').fill(username);
	await page.locator('input[name="wpPassword"]').fill(password);
	await page.locator('input[name="retype"]').fill(password);
	await page.locator('#wpCreateaccount').click();
	await expect(page.locator('body')).toContainText('Your account has been created.', { timeout: 30000 } );
	expect(errors).toEqual([]);
} );

test('honeypot forces plain-text step-up after proof-of-work', async ( { page } ) => {
	const errors = [];
	page.on('pageerror', error => errors.push(error.message));

	await page.goto('/index.php?title=Special:CreateAccount');
	await expect(page.locator('altcha-widget')).toBeVisible();
	await solvedPayload(page, 'captchaWord');
	const captchaId = await page.locator('input[name="captchaId"]').inputValue();
	const username = `ALTCHAStepUp${Date.now()}`;
	const password = 'ci-only-password-ALTCHA';
	await page.locator('input[name="altcha_website"]').evaluate(element => {
		element.value = 'automated-bot';
	});
	await page.locator('input[name="wpName"]').evaluate((element, value) => {
		element.value = value;
	}, username);
	await page.locator('input[name="wpPassword"]').evaluate((element, value) => {
		element.value = value;
	}, password);
	await page.locator('input[name="retype"]').evaluate((element, value) => {
		element.value = value;
	}, password);
	await page.locator('#wpCreateaccount').click();

	await expect(page.getByText('Type the CI passphrase to continue.', { exact: true })).toBeVisible({ timeout: 30000 });
	const answer = page.locator('input[name="captchaWord"]');
	await expect(answer).toBeVisible();
	await expect(page.locator('altcha-widget')).toHaveCount(0);
	await expect(page.locator('input[name="captchaId"]')).toHaveValue(captchaId);
	expect(await page.content()).not.toContain('correct-horse-42');

	await answer.fill('correct-horse-42');
	await page.locator('input[name="wpName"]').fill(username);
	await page.locator('input[name="wpPassword"]').fill(password);
	await page.locator('input[name="retype"]').fill(password);
	await page.locator('#wpCreateaccount').click();
	await expect(page.locator('body')).toContainText('Your account has been created.', { timeout: 30000 } );
	expect(errors).toEqual([]);
} );

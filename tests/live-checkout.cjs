// Requires Playwright in NODE_PATH or node_modules; only submit public demo test cards.
const fs = require('fs');
const { chromium } = require('playwright');
(async () => {
  const checkout = JSON.parse(fs.readFileSync(process.argv[2], 'utf8'));
  if (!checkout.redirect_url.startsWith('https://checkout.begateway.com/')) throw new Error('Demo checkout only');
  const browser = await chromium.launch({headless: true,
    ...(process.env.CHROMIUM_EXECUTABLE ? {executablePath: process.env.CHROMIUM_EXECUTABLE} : {}),
    args: ['--no-sandbox']});
  try {
    const page = await browser.newPage();
    await page.goto(checkout.redirect_url);
    const frame = page.frameLocator('iframe').first();
    await frame.locator('#cc-number').waitFor({timeout: 60000});
    if (!(await frame.locator('body').innerText()).includes('TEST MODE')) throw new Error('Test-mode label missing');
    await frame.locator('#cc-number').fill(process.argv[3] === 'decline' ? '4005550000000019' : '4200000000000000');
    await frame.getByPlaceholder('MM / YY').fill('01 / 30');
    await frame.locator('input[name="verification_value"]').fill('123');
    await frame.locator('input').nth(3).fill('John Doe');
    await frame.getByRole('button', {name: /Pay 1.23 EUR/}).click();
    await page.waitForTimeout(12000);
    for (const f of page.frames()) {
      const body = await f.locator('body').innerText().catch(() => '');
      console.log(body.slice(0, 1500));
    }
    const expected = process.argv[3] === 'decline' ? /declin|fail|reject|not.*process/i : /Success/;
    const bodies = await Promise.all(page.frames().map(f => f.locator('body').innerText().catch(() => '')));
    if (!expected.test(bodies.join(' '))) throw new Error('Expected checkout outcome missing');
    // Print no token-bearing URL or network payload.
    console.log('Browser card submission complete; verify real webhook and order history.');
  } finally { await browser.close(); }
})().catch(error => { console.error(error.message.replace(/token=[^\s]+/g, 'token=[redacted]')); process.exit(1); });

/**
 * Accessibility check (WCAG 2.1 AA) for every page, with axe — lesson 25.
 *
 * Needs the app running with the demo data (backend + `pnpm build && pnpm start`,
 * or `pnpm dev`). Then, in another terminal:
 *
 *   pnpm exec playwright install chromium   # once, downloads the test browser
 *   pnpm a11y
 *
 * It logs in as the demo owner and checks each page at desktop and phone size,
 * plus a few states a plain page load doesn't show (a menu open, form errors).
 * It also checks reflow: nothing may scroll sideways at 320px (WCAG 1.4.10).
 * Exit code 1 if anything is found, so it can run in CI later.
 */
import { AxeBuilder } from "@axe-core/playwright";
import { chromium, devices } from "playwright";

const BASE = process.env.BASE_URL ?? "http://localhost:3000";
const PUBLIC_PAGES = ["/login", "/register", "/forgot-password", "/reset-password?token=example&email=lawyer%40demo.test"];
const PAGES = [
  "/dashboard", "/matters", "/matters/new", "/matters/2", "/matters/2/edit", "/pipeline",
  "/contacts", "/contacts/new", "/contacts/1", "/conflicts", "/conflicts/new", "/calendar",
  "/time", "/billing", "/billing/receivables", "/invoices/1", "/search?q=rivera",
  "/settings/members", "/settings/pipelines", "/settings/reminders", "/settings/email",
  "/settings/rates", "/settings/security", "/settings/audit-log", "/settings/export",
];
const TAGS = ["wcag2a", "wcag2aa", "wcag21a", "wcag21aa", "best-practice"];
const SIZES = { desktop: { viewport: { width: 1280, height: 900 } }, phone: devices["iPhone 13"], narrow: { viewport: { width: 320, height: 640 } } };

const problems = [];

async function logIn(page) {
  await page.goto(`${BASE}/login`);
  await page.fill("input[name=email]", "owner@demo.test");
  await page.fill("input[name=password]", "demo-password-123");
  await page.click("button[type=submit]");
  await page.waitForURL("**/dashboard");
}

/** @param {string[]} disable rules to skip for this check */
async function axe(page, where, disable = []) {
  const result = await new AxeBuilder({ page }).withTags(TAGS).disableRules(disable).analyze();
  for (const violation of result.violations) {
    for (const node of violation.nodes) {
      problems.push(`${where}: [${violation.impact}] ${violation.id}: ${violation.help}\n    at ${node.target.join(" ")}`);
    }
  }
}

async function open(page, path) {
  await page.goto(BASE + path, { waitUntil: "networkidle" });
  await page.waitForTimeout(300);
}

// CHROMIUM_PATH: use an already-installed Chrome instead of Playwright's download.
const browser = await chromium.launch(process.env.CHROMIUM_PATH ? { executablePath: process.env.CHROMIUM_PATH } : {});

for (const size of ["desktop", "phone"]) {
  const page = await (await browser.newContext(SIZES[size])).newPage();
  for (const path of PUBLIC_PAGES) {
    await open(page, path);
    await axe(page, `${size} ${path}`);
  }
  await logIn(page);
  for (const path of PAGES) {
    await open(page, path);
    await axe(page, `${size} ${path}`);

    if (path === "/dashboard") {
      const opener = size === "phone" ? page.getByRole("button", { name: "Open menu" }) : page.getByRole("button", { name: /account menu/ });
      await opener.click();
      await page.waitForTimeout(400);
      // A pop-up menu lives outside the page's landmarks by design (it floats on top), so "region" is skipped here.
      await axe(page, `${size} ${path} (menu open)`, ["region"]);
      await page.keyboard.press("Escape");
    }
    if (path === "/contacts/new" || path === "/matters/new") {
      await page.locator("main form").first().evaluate((form) => form.setAttribute("novalidate", ""));
      await page.locator("main button[type=submit]").first().click();
      await page.waitForTimeout(800);
      await axe(page, `${size} ${path} (errors shown)`);
    }
  }
}

// Reflow: at 320px wide (a small phone, or 400% zoom) nothing should push the page sideways.
const narrow = await (await browser.newContext(SIZES.narrow)).newPage();
for (const path of PUBLIC_PAGES) {
  await open(narrow, path);
  await checkReflow(narrow, path);
}
await logIn(narrow);
for (const path of PAGES) {
  await open(narrow, path);
  await checkReflow(narrow, path);
}

async function checkReflow(page, path) {
  const extra = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
  if (extra > 0) problems.push(`320px ${path}: the page is ${extra}px wider than the screen (WCAG 1.4.10 reflow)`);
}

await browser.close();

if (problems.length) {
  console.log(`${problems.length} accessibility problem(s):\n`);
  console.log(problems.join("\n"));
  process.exit(1);
}
console.log(`No accessibility problems found on ${PUBLIC_PAGES.length + PAGES.length} pages (desktop, phone and 320px).`);

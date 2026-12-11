import { afterAll, beforeAll, expect, test } from "vitest";
import { chromium, type Browser } from "@playwright/test";
import { readFileSync } from "node:fs";
import { transformWithEsbuild } from "vite";

let browser: Browser;
let source: string;
beforeAll(async () => {
  browser = await chromium.launch({ headless: true });
  source = (
    await transformWithEsbuild(
      readFileSync(new URL("../../resources/js/nexi-result.ts", import.meta.url), "utf8"),
      "nexi-result.ts",
    )
  ).code;
});
afterAll(async () => browser?.close());

async function resultPage(forbidden = false) {
  const page = await browser.newPage();
  await page.clock.install();
  let calls = 0;
  await page.route("https://merchant.test/**", async (route) => {
    if (route.request().url().includes("/status")) {
      calls++;
      await route.fulfill({
        status: forbidden ? 403 : 200,
        json:
          calls > 1
            ? { title: "Pagamento ricevuto", message: "Ordine confermato.", poll: false }
            : {
                title: "Pagamento ricevuto",
                message: "Conferma ordine in elaborazione.",
                poll: true,
              },
      });
    } else if (route.request().url().endsWith(".js")) {
      await route.fulfill({
        contentType: "text/javascript",
        body: source + ";setupNexiResults();",
      });
    } else {
      await route.fulfill({
        contentType: "text/html",
        body: `<div data-nexi-result data-status-url="/status?return_token=test"><h1 data-nexi-result-title>In attesa</h1><p data-nexi-result-message>Attendere</p><p data-nexi-result-updates>Aggiornamento automatico</p></div><script type="module" src="/result.js"></script>`,
      });
    }
  });
  await page.goto("https://merchant.test/result");
  await page.waitForFunction(
    () => document.querySelector<HTMLElement>("[data-nexi-result]")?.dataset.initialized === "true",
  );
  return { page, calls: () => calls };
}

test("updates payment and order confirmation without refreshing and stops when confirmed", async () => {
  const { page, calls } = await resultPage();
  try {
    await page.clock.fastForward(5000);
    await page.getByText("Conferma ordine in elaborazione.").waitFor();
    await page.clock.fastForward(5000);
    await page.getByText("Ordine confermato.").waitFor();
    await page.clock.fastForward(20000);
    expect(calls()).toBe(2);
    expect(await page.locator("[data-nexi-result-updates]").isHidden()).toBe(true);
  } finally {
    await page.close();
  }
});

test("stops polling an invalid capability without replacing the verified payment state", async () => {
  const { page, calls } = await resultPage(true);
  try {
    await page.clock.fastForward(5000);
    await page.getByText("La conferma sta richiedendo più tempo.", { exact: false }).waitFor();
    await page.clock.fastForward(20000);
    expect(calls()).toBe(1);
    expect(await page.locator("[data-nexi-result-title]").textContent()).toBe("In attesa");
  } finally {
    await page.close();
  }
});

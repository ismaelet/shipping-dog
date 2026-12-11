import { afterAll, beforeAll, expect, test } from "vitest";
import { chromium, type Browser } from "@playwright/test";
import { createHash } from "node:crypto";
import { readFileSync } from "node:fs";
import { transformWithEsbuild } from "vite";

let browser: Browser;
let source: string;
const origin = "https://xpaysandbox.nexigroup.com";
const sdk = `class Build {
  constructor(options) {
    this.options = options;
    if (window.sdkListener) window.removeEventListener('message', window.sdkListener);
    window.sdkListener = event => {
      if (event.data.event === 'READY') options.onAllFieldsLoaded();
      if (event.data.event === 'BUILD_FLOW_STATE_CHANGE') options.onBuildFlowStateChange(event.data, event.data.state);
    };
    window.addEventListener('message', window.sdkListener);
  }
  confirmData(loader) {
    loader();
    this.options.onBuildFlowStateChange({}, 'READY_FOR_PAYMENT');
    this.options.onBuildFlowStateChange({}, 'READY_FOR_PAYMENT');
  }
  clickAction(id) {
    const frame = document.getElementById(id);
    frame.contentWindow.postMessage({event:'select'}, new URL(frame.src).origin);
  }
}`;
const integrity = "sha384-" + createHash("sha384").update(sdk).digest("base64");

beforeAll(async () => {
  browser = await chromium.launch({ headless: true });
  source = (
    await transformWithEsbuild(
      readFileSync(new URL("../../resources/js/nexi-build.ts", import.meta.url), "utf8"),
      "nexi-build.ts",
    )
  ).code;
});
afterAll(async () => browser?.close());

async function checkout(untrustedFields = false, emailSupplied = false) {
  const page = await browser.newPage();
  let submissions = 0;
  const flow = {
    state: "PAYMENT_METHOD_SELECTION",
    fields: [{ id: "PAY_WITH_CARD", type: "ACTION", src: origin + "/select" }],
  };
  await page.route("https://merchant.test/**", async (route) => {
    if (route.request().method() === "POST") {
      submissions++;
      await route.fulfill({ contentType: "text/html", body: "<h1>Verification result</h1>" });
    } else if (route.request().url().endsWith("/checkout.js")) {
      await route.fulfill({ contentType: "text/javascript", body: source + ";setupNexiBuild();" });
    } else {
      await route.fulfill({
        contentType: "text/html",
        body: `<form data-nexi-build data-email-supplied="${emailSupplied ? 1 : 0}" data-origin="${origin}" data-sdk="${origin}/sdk.js" data-integrity="${integrity}" data-flow='${JSON.stringify(flow)}' method="POST" action="/finalize">
      <div data-nexi-fields></div><p data-nexi-status></p>
      <input type="checkbox" name="privacy" value="1" required>
      <button type="button" data-nexi-confirm disabled>Pay</button>
      </form><script type="module" src="/checkout.js"></script>`,
      });
    }
  });
  await page.route(origin + "/**", async (route) => {
    if (route.request().url().endsWith("/sdk.js")) {
      await route.fulfill({
        contentType: "text/javascript",
        headers: { "Access-Control-Allow-Origin": "*" },
        body: sdk,
      });
    } else if (route.request().url().endsWith("/select")) {
      const fields = [
        {
          id: "CARD_NUMBER",
          type: "TEXT",
          src: untrustedFields ? "https://attacker.example/card" : origin + "/card",
        },
      ];
      if (emailSupplied)
        fields.push({ id: "CARDHOLDER_EMAIL", type: "TEXT", src: origin + "/email" });
      await route.fulfill({
        contentType: "text/html",
        body: `<script>window.addEventListener('message', event => { if(event.data.event === 'select') parent.postMessage({event:"BUILD_FLOW_STATE_CHANGE",state:"CARD_DATA_COLLECTION",fieldSet:{fields:${JSON.stringify(fields)}}},"https://merchant.test"); });parent.postMessage({event:'READY'},'https://merchant.test')</script>`,
      });
    } else {
      await route.fulfill({
        contentType: "text/html",
        body: "<input aria-label='Card number'><script>parent.postMessage({event:'READY'},'https://merchant.test')</script>",
      });
    }
  });
  await page.goto("https://merchant.test/checkout");
  return { page, count: () => submissions };
}

test("renders card fields, requires consent, ignores foreign messages and submits finalization once", async () => {
  const { page, count } = await checkout();
  try {
    await page.frameLocator("#CARD_NUMBER").getByRole("textbox").waitFor();
    await page.waitForFunction(
      () => !document.querySelector<HTMLButtonElement>("[data-nexi-confirm]")!.disabled,
    );
    // Merchant-origin messages cannot spoof a Nexi iframe's completion event.
    await page.evaluate(() =>
      window.postMessage({ event: "BUILD_FLOW_STATE_CHANGE", state: "PAYMENT_COMPLETE" }, "*"),
    );
    await page.getByRole("button", { name: "Pay" }).click();
    expect(count()).toBe(0);
    await page.getByRole("checkbox").check();
    await page.getByRole("button", { name: "Pay" }).click();
    await page.getByRole("heading", { name: "Verification result" }).waitFor();
    expect(count()).toBe(1);
  } finally {
    await page.close();
  }
}, 20000);

test("rejects iframe URLs outside the exact Nexi origin", async () => {
  const { page, count } = await checkout(true);
  try {
    await page.getByText("Sessione non disponibile.", { exact: false }).waitFor();
    expect(await page.locator("iframe[src^='https://attacker.example']").count()).toBe(0);
    expect(await page.getByRole("button", { name: "Pay" }).isDisabled()).toBe(true);
    expect(count()).toBe(0);
  } finally {
    await page.close();
  }
}, 20000);

test("retains prefilled provider email fields without asking the customer again", async () => {
  const { page, count } = await checkout(false, true);
  try {
    await page.locator("#CARDHOLDER_EMAIL").waitFor({ state: "attached" });
    expect(await page.locator('[data-nexi-field="CARDHOLDER_EMAIL"]').isHidden()).toBe(true);
    expect(await page.locator("#CARDHOLDER_EMAIL").count()).toBe(1);
    expect(count()).toBe(0);
  } finally {
    await page.close();
  }
}, 20000);

type ResultState = { title: string; message: string; poll: boolean };

export function setupNexiResults() {
  document.querySelectorAll<HTMLElement>("[data-nexi-result]").forEach((root) => {
    if (root.dataset.initialized) return;
    root.dataset.initialized = "true";
    const title = root.querySelector<HTMLElement>("[data-nexi-result-title]")!;
    const message = root.querySelector<HTMLElement>("[data-nexi-result-message]")!;
    const updates = root.querySelector<HTMLElement>("[data-nexi-result-updates]")!;
    const controller = new AbortController();
    let timer: ReturnType<typeof setTimeout>;
    let stopped = false;
    let attempts = 0;
    const stop = () => {
      stopped = true;
      clearTimeout(timer);
      controller.abort();
    };
    const unavailable = () => {
      updates.hidden = false;
      updates.textContent =
        "La conferma sta richiedendo più tempo. Puoi controllare l’ordine o contattare l’assistenza. Non ripetere il pagamento.";
      stop();
    };
    const poll = async () => {
      if (stopped || !root.isConnected) return;
      if (document.hidden) {
        timer = setTimeout(poll, 5000);
        return;
      }
      if (++attempts > 120) {
        unavailable();
        return;
      }
      const timeout = setTimeout(() => controller.abort(), 15000);
      try {
        const response = await fetch(root.dataset.statusUrl!, {
          headers: { Accept: "application/json" },
          cache: "no-store",
          referrerPolicy: "no-referrer",
          signal: controller.signal,
        });
        if ([403, 404].includes(response.status)) {
          unavailable();
          return;
        }
        if (!response.ok) throw new Error("Status unavailable");
        const state = (await response.json()) as ResultState;
        if (
          typeof state.title !== "string" ||
          typeof state.message !== "string" ||
          typeof state.poll !== "boolean"
        ) {
          throw new Error("Invalid status");
        }
        title.textContent = state.title;
        message.textContent = state.message;
        if (!state.poll) {
          updates.hidden = true;
          stop();
        }
      } catch {
        if (controller.signal.aborted) {
          if (!stopped) unavailable();
          return;
        }
        // Retry transient failures without replacing the verified payment message.
      } finally {
        clearTimeout(timeout);
      }
      if (!stopped) timer = setTimeout(poll, 5000);
    };
    timer = setTimeout(poll, 5000);
    document.addEventListener("livewire:navigating", stop, { once: true });
    window.addEventListener("pagehide", stop, { once: true });
  });
}

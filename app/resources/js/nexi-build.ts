type Field = { id: string; src: string; type: string };
type Flow = { state: string; fields?: Field[] };
type EventData = { fieldSet?: { fields?: Field[] }; errorCode?: string; id?: string };

declare const Build: new (options: {
  cssLink?: string;
  defaultComponentCssClassName: string;
  defaultContainerCssClassName: string;
  onBuildFlowStateChange: (event: EventData, state: string) => void;
  onBuildError: (event: EventData) => void;
  onConfirmError: (event: EventData) => void;
  onGdiError: (event: EventData) => void;
  onComponentUnavailable: (event: EventData) => void;
  onAllFieldsLoaded: () => void;
}) => {
  confirmData: (loader: () => void) => void;
  clickAction: (id: string) => void;
  customizeComponent: (componentClass: string, containerClass: string) => void;
};

const labels: Record<string, string> = {
  PAY_WITH_CARD: "Pagamento con carta",
  CARD_NUMBER: "Numero della carta",
  EXPIRATION_DATE: "Scadenza",
  SECURITY_CODE: "Codice di sicurezza",
  CARDHOLDER_NAME: "Nome del titolare",
  CARDHOLDER_SURNAME: "Cognome del titolare",
  CARDHOLDER_EMAIL: "Email del titolare",
  PRIVACY_CONDITIONS: "Condizioni Nexi",
};

export function trustedField(field: Field, origin: string): boolean {
  try {
    const url = new URL(field.src);
    return (
      Object.hasOwn(labels, field.id) &&
      url.origin === origin &&
      !url.username &&
      !url.password &&
      ["TEXT", "ACTION"].includes(field.type)
    );
  } catch {
    return false;
  }
}

async function setup(form: HTMLFormElement) {
  if (form.dataset.initialized) return;
  form.dataset.initialized = "true";
  const fields = form.querySelector<HTMLElement>("[data-nexi-fields]")!;
  const status = form.querySelector<HTMLElement>("[data-nexi-status]")!;
  const button = form.querySelector<HTMLButtonElement>("[data-nexi-confirm]")!;
  const origin = form.dataset.origin!;
  const flow = JSON.parse(form.dataset.flow!) as Flow;
  let busy = false;
  let submitted = false;
  let cardSelected = false;
  let state = flow.state;
  let sdk: InstanceType<typeof Build>;

  const fail = (event: EventData = {}) => {
    if (event.id === "CARDHOLDER_EMAIL") {
      const emailField = fields.querySelector<HTMLElement>('[data-nexi-field="CARDHOLDER_EMAIL"]');
      if (emailField) emailField.hidden = false;
    }
    // Never log event payloads, which may contain payment/session data.
    const terminal = ["HF0003", "HF0007", "HF0009"].includes(event.errorCode ?? "");
    busy = false;
    button.disabled = terminal;
    status.textContent = terminal
      ? "Sessione non disponibile. Torna all'ordine o contatta l'assistenza. Non ripetere il pagamento."
      : "Controlla i dati nei campi Nexi. Se il problema persiste, contatta l'assistenza.";
  };

  const render = (items: Field[]) => {
    if (
      !Array.isArray(items) ||
      !items.length ||
      items.some((field) => !trustedField(field, origin))
    ) {
      throw new Error("Untrusted fields");
    }
    fields.replaceChildren();
    for (const field of items) {
      const wrapper = document.createElement("div");
      wrapper.dataset.nexiField = field.id;
      wrapper.hidden = field.id === "CARDHOLDER_EMAIL" && form.dataset.emailSupplied === "1";
      wrapper.className = ["EXPIRATION_DATE", "SECURITY_CODE"].includes(field.id)
        ? "grid min-w-0 content-start gap-1"
        : "col-span-2 grid min-w-0 content-start gap-1";
      const label = document.createElement("p");
      label.className = "text-heading-400 text-sm font-medium";
      label.textContent = labels[field.id];
      const frame = document.createElement("iframe");
      frame.id = field.id;
      frame.title = labels[field.id];
      frame.src = field.src;
      frame.className =
        field.id === "PAY_WITH_CARD"
          ? "w-full h-48 border-0"
          : "w-full h-[3.125rem] rounded-lg border-0";
      frame.referrerPolicy = "no-referrer";
      wrapper.append(label, frame);
      fields.append(wrapper);
    }
  };

  // Tighten the SDK's message filtering: exact origin and a frame on this form.
  const guard = (event: MessageEvent) => {
    const frames = Array.from(fields.querySelectorAll("iframe"));
    if (event.origin !== origin || !frames.some((frame) => frame.contentWindow === event.source)) {
      if (event.data && typeof event.data === "object" && "event" in event.data) {
        event.stopImmediatePropagation();
      }
    }
  };
  window.addEventListener("message", guard, true);
  document.addEventListener(
    "livewire:navigating",
    () => window.removeEventListener("message", guard, true),
    { once: true },
  );

  const submit = () => {
    if (submitted || !form.reportValidity()) return;
    submitted = true;
    busy = true;
    button.disabled = true;
    status.textContent = "Verifica del pagamento in corso. Non chiudere la pagina.";
    form.requestSubmit();
  };
  form.addEventListener("submit", (event) => {
    // Enter must not bypass Nexi's confirmData step.
    if (!submitted) event.preventDefault();
  });

  try {
    if (typeof Build === "undefined") {
      const script = document.createElement("script");
      script.src = form.dataset.sdk!;
      script.integrity = form.dataset.integrity!;
      script.crossOrigin = "anonymous";
      await new Promise<void>((resolve, reject) => {
        script.onload = () => resolve();
        script.onerror = () => reject(new Error("SDK unavailable"));
        document.head.append(script);
      });
    }
    const options = {
      cssLink: form.dataset.fieldCss,
      defaultComponentCssClassName: document.documentElement.classList.contains("dark")
        ? "dark"
        : "light",
      defaultContainerCssClassName: document.documentElement.classList.contains("dark")
        ? "dark"
        : "light",
      onBuildFlowStateChange: (event: EventData, nextState: string) => {
        state = nextState;
        if (state === "CARD_DATA_COLLECTION") {
          try {
            render(event.fieldSet?.fields ?? []);
            sdk = new Build(options);
            status.textContent = "Inserisci i dati della carta nei campi sicuri Nexi.";
          } catch {
            fail({ errorCode: "HF0007" });
          }
        } else if (["READY_FOR_PAYMENT", "PAYMENT_COMPLETE"].includes(state)) {
          // The server checks Nexi state itself; browser events never establish payment.
          submit();
        }
      },
      onBuildError: fail,
      onConfirmError: fail,
      onGdiError: () => fail({ errorCode: "HF0009" }),
      onComponentUnavailable: () => fail({ errorCode: "HF0007" }),
      onAllFieldsLoaded: () => {
        if (state === "PAYMENT_METHOD_SELECTION" && !cardSelected) {
          cardSelected = true;
          sdk.clickAction("PAY_WITH_CARD");
        }
        if (!busy && !submitted) button.disabled = false;
      },
    };
    sdk = new Build(options);
    const themeObserver = new MutationObserver(() => {
      const theme = document.documentElement.classList.contains("dark") ? "dark" : "light";
      options.defaultComponentCssClassName = theme;
      options.defaultContainerCssClassName = theme;
      sdk.customizeComponent(theme, theme);
    });
    themeObserver.observe(document.documentElement, {
      attributes: true,
      attributeFilter: ["class"],
    });
    document.addEventListener("livewire:navigating", () => themeObserver.disconnect(), {
      once: true,
    });
    if (flow.fields) render(flow.fields);
    else if (
      ["READY_FOR_PAYMENT", "PAYMENT_COMPLETE", "REDIRECTED_TO_EXTERNAL_DOMAIN"].includes(state)
    ) {
      button.disabled = false;
    }
    status.textContent =
      state === "PAYMENT_METHOD_SELECTION"
        ? "Seleziona il pagamento con carta qui sopra."
        : "Completa il pagamento con Nexi. Se hai già pagato, attendi la conferma.";
    button.addEventListener("click", () => {
      if (busy || submitted || !form.reportValidity()) return;
      if (
        ["READY_FOR_PAYMENT", "PAYMENT_COMPLETE", "REDIRECTED_TO_EXTERNAL_DOMAIN"].includes(state)
      ) {
        submit();
      } else if (state === "CARD_DATA_COLLECTION") {
        sdk.confirmData(() => {
          busy = true;
          button.disabled = true;
          status.textContent = "Verifica dei dati Nexi in corso…";
        });
      }
    });
  } catch {
    fail({ errorCode: "HF0007" });
  }
}

export function setupNexiBuild() {
  document.querySelectorAll<HTMLFormElement>("[data-nexi-build]").forEach((form) => {
    void setup(form);
  });
}

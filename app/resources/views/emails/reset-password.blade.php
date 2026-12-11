<x-layouts.email>
    <h2>Reimposta la tua password</h2>
    <p>Abbiamo ricevuto una richiesta per reimpostare la password del tuo account.</p>
    <p>Per scegliere una nuova password, clicca sul link qui sotto:</p>
    <p style="padding: 24px 0; text-align: center">
        {{-- Inline values mirror primary-400, primary-500 and surface-400 for email clients without CSS variable support. --}}
        <x-button
            :href="$resetUrl"
            style="
                display: inline-block;
                padding: 18px 32px;
                border-radius: 9999px;
                background-color: #ff6900;
                background-image: linear-gradient(to right, #ff6900, #f54900);
                color: #fff;
                font-family: Poppins, Arial, sans-serif;
                font-size: 16px;
                line-height: 1.5;
                text-align: center;
                text-decoration: none;
            "
        >Reimposta la password</x-button>
    </p>
    <p>Il link scadrà tra {{ $expiresInMinutes }} minuti.</p>
    <p>Se non hai richiesto di reimpostare la password, puoi ignorare questa email.</p>
    <p>Se il link non funziona, copia e incolla questo indirizzo nel browser:</p>
    <p><a href="{{ $resetUrl }}">{{ $resetUrl }}</a></p>
</x-layouts.email>

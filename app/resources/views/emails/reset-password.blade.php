<x-layouts.email>
	<img
		src="{{ $message->embed(resource_path('images/email-logo.png')) }}"
		alt="Shipping Dog"
		width="180"
	/>
	<h2>Reimposta la tua password</h2>
	<p>Abbiamo ricevuto una richiesta per reimpostare la password del tuo account.</p>
	<p>Per scegliere una nuova password, clicca sul link qui sotto:</p>
	<p><a href="{{ $resetUrl }}">Reimposta la password</a></p>
	<p>Il link scadrà tra {{ $expiresInMinutes }} minuti.</p>
	<p>Se non hai richiesto di reimpostare la password, puoi ignorare questa email.</p>
	<p>Se il link non funziona, copia e incolla questo indirizzo nel browser:</p>
	<p><a href="{{ $resetUrl }}">{{ $resetUrl }}</a></p>
</x-layouts.email>

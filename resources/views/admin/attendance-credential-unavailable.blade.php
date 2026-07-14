<!doctype html>
<html lang="it">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Credenziale QR da rigenerare</title>
    <style>
        body { display: grid; min-height: 100vh; margin: 0; place-items: center; background: #f4f7f6; color: #18322f; font-family: system-ui, sans-serif; }
        main { width: min(34rem, calc(100% - 2rem)); padding: 2rem; border: 1px solid #d7e2df; border-radius: 1rem; background: #fff; box-shadow: 0 1rem 3rem rgb(15 118 110 / 10%); }
        h1 { margin-top: 0; font-size: 1.5rem; }
        p { line-height: 1.55; }
    </style>
</head>
<body>
<main>
    <h1>Credenziale QR da rigenerare</h1>
    <p>Il punto “{{ $attendancePoint->name }}” conserva soltanto l’hash della credenziale precedente, quindi il codice originale non può essere ricostruito.</p>
    <p>Usa l’azione esplicita “Rigenera QR” nel pannello amministrativo. Il nuovo codice resterà ristampabile finché non verrà rigenerato, revocato o il punto verrà disattivato.</p>
</main>
</body>
</html>

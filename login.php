<?php
session_start();
include 'config.php';

$error = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $username = $_POST['username'];
    $password = $_POST['password'];

    // Utilizziamo le query preparate di PDO come studiato
    $stmt = $conn->prepare("SELECT * FROM utenti WHERE username = :username");
    $stmt->execute([':username' => $username]);
    $user = $stmt->fetch();

    if ($user) {
        if (hash('sha256', $password) === $user['password']) {
            session_regenerate_id(true); // Rigenera il session ID per prevenire il Session Fixation (dirottamento sessione)
            $_SESSION['logged_in'] = true;
            $_SESSION['username'] = $username;
            $_SESSION['ruolo'] = $user['ruolo']; // Salvo il ruolo in sessione

            header("Location: index.php");
            exit;
        } else {
            $error = "Password errata.";
        }
    } else {
        $error = "Utente non trovato.";
    }
}
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Accedi - Gestionale BnB</title>
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap');
        
        body {
            font-family: 'Plus Jakarta Sans', system-ui, -apple-system, sans-serif;
            /* Sfondo fotografico a tutto schermo con overlay scuro semitrasparente */
            background-image: linear-gradient(rgba(15, 23, 42, 0.45), rgba(15, 23, 42, 0.45)), url('/images/login_bg.png');
            background-size: cover;
            background-position: center;
            background-attachment: fixed;
            height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0;
            padding: 16px;
        }

        .login-card {
            background: rgba(255, 255, 255, 0.82);
            backdrop-filter: blur(20px);
            -webkit-backdrop-filter: blur(20px);
            border: 1px solid rgba(255, 255, 255, 0.4);
            border-radius: 24px;
            box-shadow: 0 20px 40px -10px rgba(15, 23, 42, 0.35);
            width: 100%;
            max-width: 400px;
            padding: 40px 32px;
            box-sizing: border-box;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }

        .login-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 30px 50px -10px rgba(15, 23, 42, 0.45);
        }

        .brand-logo-container {
            display: flex;
            flex-direction: column;
            align-items: center;
            margin-bottom: 32px;
        }

        .brand-logo-icon {
            margin-bottom: 12px;
            filter: drop-shadow(0 4px 10px rgba(225, 29, 72, 0.25));
        }

        .brand-title {
            font-size: 1.4rem;
            font-weight: 800;
            letter-spacing: 0.5px;
            color: #0f172a;
            margin-bottom: 4px;
        }

        .brand-subtitle {
            font-size: 0.85rem;
            color: #475569;
            font-weight: 600;
        }

        .text-accent-primary {
            color: #e11d48;
        }

        .form-label {
            font-weight: 700;
            color: #475569;
            font-size: 0.75rem;
            margin-bottom: 6px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .form-control {
            background: rgba(255, 255, 255, 0.85);
            border: 1px solid #cbd5e1;
            color: #0f172a;
            padding: 12px 16px;
            border-radius: 12px;
            font-size: 0.95rem;
            transition: all 0.2s ease;
        }

        .form-control:focus {
            background: #ffffff;
            border-color: #e11d48;
            box-shadow: 0 0 0 4px rgba(225, 29, 72, 0.15);
            color: #0f172a;
        }

        .btn-login {
            background: #e11d48;
            color: #ffffff;
            border: none;
            padding: 12px;
            border-radius: 12px;
            font-weight: 700;
            font-size: 0.95rem;
            transition: all 0.2s ease;
            margin-top: 12px;
            box-shadow: 0 4px 12px rgba(225, 29, 72, 0.2);
        }

        .btn-login:hover {
            background: #be123c;
            color: #ffffff;
            box-shadow: 0 6px 16px rgba(225, 29, 72, 0.3);
        }

        .btn-login:active {
            transform: scale(0.98);
        }

        .alert-custom {
            background: rgba(254, 242, 242, 0.95);
            border: 1px solid #fee2e2;
            color: #ef4444;
            border-radius: 12px;
            padding: 12px 16px;
            font-size: 0.85rem;
            font-weight: 600;
            margin-bottom: 24px;
            text-align: center;
        }

        .password-wrapper {
            position: relative;
        }

        .password-toggle {
            position: absolute;
            right: 14px;
            bottom: 12px;
            border: none;
            background: none;
            cursor: pointer;
            color: #64748b;
            padding: 0;
            z-index: 5;
            font-size: 1.1rem;
            transition: color 0.2s ease;
        }

        .password-toggle:hover {
            color: #e11d48;
        }

        .password-toggle:focus {
            outline: none;
            box-shadow: none;
        }

        /* Nascondiamo l'occhio di default nativo di Edge/Internet Explorer */
        input::-ms-reveal,
        input::-ms-clear {
            display: none;
        }
    </style>
</head>
<body>

<div class="login-card">
    <div class="brand-logo-container">
        <!-- Icona SVG logo BnB (casa + letto minimal) -->
        <svg xmlns="http://www.w3.org/2000/svg" width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="#e11d48" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" class="brand-logo-icon">
            <path d="M3 10L12 3l9 7v10a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/>
            <path d="M7 14h10M7 17h10M7 14v3M17 15v2"/>
            <circle cx="9" cy="12.5" r="1"/>
        </svg>
        <div class="brand-title">GESTIONALE <span class="text-accent-primary">BNB</span></div>
        <div class="brand-subtitle">Accedi per gestire la tua struttura</div>
    </div>

    <?php if ($error): ?>
        <div class="alert-custom"><?= $error ?></div>
    <?php endif; ?>

    <form method="POST" class="d-flex flex-column gap-3">
        <div>
            <label class="form-label">Username</label>
            <input type="text" name="username" class="form-control" placeholder="Inserisci il tuo username" required autocomplete="username">
        </div>

        <div class="password-wrapper">
            <label class="form-label">Password</label>
            <input type="password" name="password" id="password" class="form-control" placeholder="Inserisci la tua password" required autocomplete="current-password" style="padding-right: 42px;">
            <button type="button" id="togglePassword" class="password-toggle" tabindex="-1">
                <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="currentColor" class="bi bi-eye" viewBox="0 0 16 16" id="eyeIcon" style="display: block;">
                    <path d="M16 8s-3-5.5-8-5.5S0 8 0 8s3 5.5 8 5.5S16 8 16 8M1.173 8a13 13 0 0 1 1.66-2.043C4.12 4.668 5.88 4 8 4s3.88.668 5.168 1.957A13 13 0 0 1 14.828 8q-.086.13-.195.288c-.335.48-.83 1.12-1.465 1.755C11.879 11.332 10.119 12 8 12s-3.879-.668-5.168-1.957A13 13 0 0 1 1.173 8z"/>
                    <path d="M8 5.5a2.5 2.5 0 1 0 0 5 2.5 2.5 0 0 0 0-5M4.5 8a3.5 3.5 0 1 1 7 0 3.5 3.5 0 0 1-7 0"/>
                </svg>
            </button>
        </div>

        <button type="submit" class="btn-login btn w-100">Accedi</button>
    </form>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.getElementById('togglePassword').addEventListener('click', function () {
    const passwordInput = document.getElementById('password');
    const eyeIcon = document.getElementById('eyeIcon');
    const type = passwordInput.getAttribute('type') === 'password' ? 'text' : 'password';
    passwordInput.setAttribute('type', type);
    
    if (type === 'password') {
        eyeIcon.innerHTML = `
            <path d="M16 8s-3-5.5-8-5.5S0 8 0 8s3 5.5 8 5.5S16 8 16 8M1.173 8a13 13 0 0 1 1.66-2.043C4.12 4.668 5.88 4 8 4s3.88.668 5.168 1.957A13 13 0 0 1 14.828 8q-.086.13-.195.288c-.335.48-.83 1.12-1.465 1.755C11.879 11.332 10.119 12 8 12s-3.879-.668-5.168-1.957A13 13 0 0 1 1.173 8z"/>
            <path d="M8 5.5a2.5 2.5 0 1 0 0 5 2.5 2.5 0 0 0 0-5M4.5 8a3.5 3.5 0 1 1 7 0 3.5 3.5 0 0 1-7 0"/>
        `;
    } else {
        eyeIcon.innerHTML = `
            <path d="M13.359 11.238C15.06 9.72 16 8 16 8s-3-5.5-8-5.5a7 7 0 0 0-2.79.588l.77.771A6 6 0 0 1 8 3.5c2.12 0 3.879 1.168 5.168 2.457A13 13 0 0 1 14.828 8q-.086.13-.195.288c-.335.48-.83 1.12-1.465 1.755q-.247.248-.517.486z"/>
            <path d="M11.297 9.176a3.5 3.5 0 0 0-4.474-4.474l.823.823a2.5 2.5 0 0 1 2.829 2.829zm-2.943 1.299.822.822a3.5 3.5 0 0 1-4.474-4.474l.823.823a2.5 2.5 0 0 0 2.829 2.829"/>
            <path d="M3.35 5.47q-.27.24-.518.487A13 13 0 0 0 1.172 8l.195.288c.335.48.83 1.12 1.465 1.755C4.121 11.332 5.881 12.5 8 12.5c.716 0 1.39-.133 2.02-.36l.77.772A7 7 0 0 1 8 13.5C3 13.5 0 8 0 8s.939-1.721 2.641-3.238l.708.709zm10.296 8.884-12-12 .708-.707 12 12z"/>
        `;
    }
});
</script>
</body>
</html>

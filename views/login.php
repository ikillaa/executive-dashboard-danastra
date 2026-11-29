<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Danastra Credit Risk</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            min-height: 100vh;
            margin: 0;
            padding: 24px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #fff;
            font-family: "Segoe UI", system-ui, sans-serif;
            background:
                repeating-linear-gradient(90deg, rgba(255,255,255,.035) 0, rgba(255,255,255,.035) 1px, transparent 1px, transparent 42px),
                repeating-linear-gradient(90deg, rgba(0,0,0,.25) 0, transparent 20px, rgba(255,255,255,.025) 42px),
                radial-gradient(circle at 50% 20%, #b52020 0%, #8f1818 35%, #3a0505 75%, #160202 100%);
        }

        .login-glass {
            width: 100%;
            max-width: 615px;
            padding: 56px 52px;
            background: rgba(255,255,255,.15);
            border: 1px solid rgba(255,255,255,.28);
            border-radius: 28px;
            box-shadow: 0 22px 50px rgba(0,0,0,.35);
            backdrop-filter: blur(18px);
            -webkit-backdrop-filter: blur(18px);
        }

        .login-brand {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 16px;
            margin: 0 auto 40px;
        }

        .brand-logo {
            display: block;
            flex: 0 0 112px;
            width: 112px;
            height: 96px;
            padding: 8px;
            object-fit: contain;
            background: #fff;
            border: 1px solid rgba(255,255,255,.55);
            border-radius: 24px;
            box-shadow: 0 8px 20px rgba(0,0,0,.14);
        }

        .brand-subtitle {
            margin: 0;
            color: rgba(255,255,255,.92);
            font-size: 17px;
            font-weight: 700;
            line-height: 1.3;
            letter-spacing: -0.01em;
            text-align: left;
        }

        .brand-subtitle > span {
            display: block;
        }

        .brand-dot {
            display: inline !important;
            padding-left: 2px;
            color: rgba(255,255,255,.78);
        }

        .form-label {
            color: #fff;
            font-weight: 650;
        }

        .form-control {
            min-height: 56px;
            font-size: 18px;
        }

        .login-button {
            min-height: 62px;
            font-size: 18px;
        }

        @media (max-width: 520px) {
            body {
                padding: 16px;
            }

            .login-glass {
                padding: 36px 24px;
                border-radius: 24px;
            }

            .login-brand {
                gap: 12px;
                margin-bottom: 30px;
            }

            .brand-logo {
                flex-basis: 88px;
                width: 88px;
                height: 76px;
                border-radius: 18px;
            }

            .brand-subtitle {
                font-size: 14px;
            }
        }

        @media (max-width: 380px) {
            .login-brand {
                flex-direction: column;
            }

            .brand-subtitle {
                text-align: center;
            }
        }
    </style>
</head>

<body>
    <main class="login-glass">
        <header class="login-brand">
            <img
                class="brand-logo"
                src="assets/logo_danastra.png"
                alt="Danastra Multi-purpose Financing"
            >

            <p class="brand-subtitle">
                <span>Executive Portfolio Dashboard<span class="brand-dot"> •</span></span>
                <span>Refinancing Risk</span>
            </p>
        </header>

        <?php if (!empty($error)): ?>
            <div class="alert alert-danger py-2 small rounded-3" role="alert">
                <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="index.php?action=do_login">
            <div class="mb-3">
                <label for="username" class="form-label small mb-1">Username</label>
                <input
                    id="username"
                    type="text"
                    name="username"
                    class="form-control rounded-pill px-3"
                    value="admin"
                    required
                    autocomplete="username"
                >
            </div>

            <div class="mb-4">
                <label for="password" class="form-label small mb-1">Password</label>
                <input
                    id="password"
                    type="password"
                    name="password"
                    class="form-control rounded-pill px-3"
                    value="danastra2026"
                    required
                    autocomplete="current-password"
                >
            </div>

            <button
                type="submit"
                class="btn btn-light text-danger fw-bold w-100 rounded-pill py-2 shadow login-button"
            >
                Masuk ke Dashboard
            </button>
        </form>
    </main>
</body>
</html>
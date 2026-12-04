<<<<<<< HEAD
<?php

require_once __DIR__ . '/classes/Auth.php';

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($email === '' || $password === '') {
        $error = 'Please enter your email and password.';
    } else {
        try {
            $auth = new Auth();
            if ($auth->login($email, $password)) {
                $user = $auth->getUser();
                $destinations = [
                    'guest' => 'guest/dashboard.php',
                    'owner' => 'owner/dashboard.php',
                    'admin' => 'admin/dashboard.php'
                ];
                if (isset($destinations[$user['role']])) {
                    header('Location: ' . $destinations[$user['role']]);
                    exit;
                }
                $auth->logout();
                $error = 'Invalid account role.';
            } else {
                $error = 'Incorrect email or password.';
            }
        } catch (Throwable $e) {
            error_log('Login failed: ' . $e->getMessage());
            $error = 'Unable to log in right now. Please try again.';
        }
    }
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Log In | StayScape</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; padding: 28px; background: #f3f1eb; color: #24261f; font-family: Arial, sans-serif; }
        .auth-shell { display: grid; grid-template-columns: 1fr 1fr; width: min(1050px, 100%); min-height: 610px; overflow: hidden; border-radius: 20px; background: #fff; box-shadow: 0 24px 70px rgba(37, 40, 32, .14); }
        .auth-story { display: flex; flex-direction: column; justify-content: space-between; padding: clamp(32px, 5vw, 64px); color: #fff; background: linear-gradient(90deg, rgba(25, 28, 25, .78), rgba(25, 28, 25, .34)), url('img/hotelbc.jpg') center/cover; }
        .brand { color: #fff; font-family: Georgia, serif; font-size: 28px; font-weight: 700; text-decoration: none; letter-spacing: -.8px; }
        .brand span { color: #d3bb90; }
        .story-copy { max-width: 430px; }
        .eyebrow { color: #d3bb90; font-size: 11px; font-weight: 700; letter-spacing: 2.5px; }
        .story-copy h1 { margin: 17px 0; font: 500 clamp(38px, 5vw, 58px)/1.08 Georgia, serif; }
        .story-copy p { color: #e2e1d9; font-size: 15px; line-height: 1.8; }
        .story-foot { color: #c9c8c0; font-size: 12px; }
        .auth-panel { display: flex; align-items: center; justify-content: center; padding: clamp(28px, 5vw, 65px); }
        .auth-form { width: 100%; max-width: 390px; }
        .auth-form h2 { margin: 0 0 9px; font: 500 34px Georgia, serif; }
        .subtitle { margin: 0 0 30px; color: #77786f; line-height: 1.6; }
        .message { margin-bottom: 20px; padding: 12px 14px; border-radius: 9px; background: #fff0ef; color: #9c2e28; font-size: 14px; }
        .field { margin-bottom: 18px; }
        label { display: block; margin-bottom: 8px; font-size: 13px; font-weight: 700; }
        input { width: 100%; min-height: 48px; padding: 12px 14px; border: 1px solid #deded7; border-radius: 9px; background: #fff; color: #24261f; font-size: 14px; }
        input:focus { outline: 2px solid #c1a977; outline-offset: 1px; }
        .submit, .browse { display: flex; width: 100%; min-height: 49px; align-items: center; justify-content: center; border: 0; border-radius: 9px; font-size: 14px; font-weight: 700; text-decoration: none; cursor: pointer; }
        .submit { margin-top: 6px; background: #252a23; color: #fff; }
        .submit:hover { background: #41483d; }
        .browse { margin-top: 11px; border: 1px solid #deded7; background: #fff; color: #35382f; }
        .browse:hover { background: #f7f6f2; }
        .switch { margin-top: 25px; color: #77786f; font-size: 14px; text-align: center; }
        .switch a { color: #786443; font-weight: 700; text-decoration: none; }
        @media (max-width: 720px) { body { padding: 12px; } .auth-shell { grid-template-columns: 1fr; } .auth-story { min-height: 250px; gap: 30px; padding: 28px; } .story-copy h1 { font-size: 39px; } .story-foot { display: none; } .auth-panel { padding: 36px 26px; } }
    </style>
</head>
<body>
    <main class="auth-shell">
        <section class="auth-story">
            <a class="brand" href="guest/dashboard.php">Stay<span>Scape.</span></a>
            <div class="story-copy">
                <div class="eyebrow">A STAY THAT FEELS LIKE YOURS</div>
                <h1>Find your place. Feel at home.</h1>
                <p>Explore welcoming stays and book with confidence. Our team is here to help make every guest feel safe and supported.</p>
            </div>
            <div class="story-foot">Thoughtful stays, with your comfort in mind.</div>
        </section>
        <section class="auth-panel">
            <div class="auth-form">
                <h2>Welcome back</h2>
                <p class="subtitle">Log in to book a stay, manage reservations, or contact the StayScape team.</p>
                <?php if ($error !== ''): ?>
                    <div class="message" role="alert"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
                <?php endif; ?>
                <form method="post" action="">
                    <div class="field">
                        <label for="email">Email address</label>
                        <input id="email" type="email" name="email" autocomplete="username" placeholder="you@example.com" required>
                    </div>
                    <div class="field">
                        <label for="password">Password</label>
                        <input id="password" type="password" name="password" autocomplete="current-password" placeholder="Enter your password" required>
                    </div>
                    <button class="submit" type="submit">Log in</button>
                </form>
                <a class="browse" href="guest/dashboard.php">Browse stays as a guest</a>
                <p class="switch">New to StayScape? <a href="register.php">Create an account</a></p>
            </div>
        </section>
    </main>
</body>
</html>
=======

<?php

require_once __DIR__ . '/classes/Auth.php';

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if (empty($email) || empty($password)) {

        $error = 'Please enter your email and password.';

    } else {

        try {

            $auth = new Auth();

            if ($auth->login($email, $password)) {

                $user = $auth->getUser();

                // Redirect according to account role
                switch ($user['role']) {

                    case 'guest':
                        header('Location: guest/dashboard.php');
                        exit;

                    case 'owner':
                        header('Location: owner/dashboard.php');
                        exit;

                    case 'admin':
                        header('Location: admin/dashboard.php');
                        exit;

                    default:
                        $auth->logout();
                        $error = 'Invalid account role.';
                }

            } else {

                $error = 'Incorrect email or password.';

            }

        } catch (Exception $e) {

            $error = 'Something went wrong. Please try again.';

        }
    }
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Login | Hotel Manager</title>

    <style>

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: Arial, sans-serif;
            background: #f4f5f7;
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
            padding: 20px;
        }

        .login-container {
            background: white;
            width: 100%;
            max-width: 420px;
            padding: 35px;
            border-radius: 15px;
            box-shadow: 0 5px 25px rgba(0,0,0,0.08);
        }

        h1 {
            text-align: center;
            margin-bottom: 10px;
            color: #222;
        }

        .subtitle {
            text-align: center;
            color: #777;
            margin-bottom: 25px;
        }

        .form-group {
            margin-bottom: 18px;
        }

        label {
            display: block;
            margin-bottom: 7px;
            font-weight: bold;
            color: #333;
        }

        input {
            width: 100%;
            padding: 12px;
            border: 1px solid #ddd;
            border-radius: 8px;
            font-size: 14px;
        }

        input:focus {
            outline: none;
            border-color: #667eea;
        }

        button {
            width: 100%;
            padding: 13px;
            border: none;
            border-radius: 8px;
            background: #252d40;
            color: white;
            font-size: 16px;
            cursor: pointer;
        }

        button:hover {
            background: #39445d;
        }

        .error {
            background: #ffe5e5;
            color: #b00020;
            padding: 12px;
            border-radius: 8px;
            margin-bottom: 18px;
            text-align: center;
        }

        .register-link {
            text-align: center;
            margin-top: 20px;
            color: #666;
        }

        .register-link a {
            color: #252d40;
            text-decoration: none;
            font-weight: bold;
        }

    </style>

</head>

<body>

    <div class="login-container">

        <h1>Welcome Back</h1>

        <p class="subtitle">
            Log in to manage your account.
        </p>

        <?php if ($error): ?>

            <div class="error">
                <?= htmlspecialchars($error) ?>
            </div>

        <?php endif; ?>

        <form method="POST" action="">

            <div class="form-group">

                <label>Email Address</label>

                <input
                    type="email"
                    name="email"
                    placeholder="Enter your email"
                    required
                >

            </div>

            <div class="form-group">

                <label>Password</label>

                <input
                    type="password"
                    name="password"
                    placeholder="Enter your password"
                    required
                >

            </div>

            <button type="submit">
                Log In
            </button>

        </form>

        <p class="register-link">
            Don't have an account?
            <a href="register.php">Create Account</a>
        </p>

    </div>

</body>

</html>
>>>>>>> ff4a8b4c497e59c6c5fac6925094ce196f914a17

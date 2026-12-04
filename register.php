<<<<<<< HEAD
<?php

require_once __DIR__ . '/classes/Auth.php';

$error = '';
$success = '';
$fullName = '';
$email = '';
$phone = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fullName = trim($_POST['full_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    if ($fullName === '' || $email === '' || $phone === '' || $password === '' || $confirmPassword === '') {
        $error = 'Please complete all fields.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } elseif (strlen($password) < 8) {
        $error = 'Password must be at least 8 characters.';
    } elseif ($password !== $confirmPassword) {
        $error = 'Passwords do not match.';
    } else {
        try {
            $auth = new Auth();
            if ($auth->register($fullName, $email, $password, $phone)) {
                $success = 'Your guest account is ready. You can now log in.';
                $fullName = '';
                $email = '';
                $phone = '';
            } else {
                $error = 'That email is already registered or registration could not be completed.';
            }
        } catch (Throwable $e) {
            error_log('Guest registration failed: ' . $e->getMessage());
            $error = 'Unable to create your account right now. Please try again.';
        }
    }
}

function e($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create a Guest Account | StayScape</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; padding: 28px; background: #f3f1eb; color: #24261f; font-family: Arial, sans-serif; }
        .auth-shell { display: grid; grid-template-columns: 1fr 1fr; width: min(1050px, 100%); min-height: 680px; overflow: hidden; border-radius: 20px; background: #fff; box-shadow: 0 24px 70px rgba(37, 40, 32, .14); }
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
        .subtitle { margin: 0 0 24px; color: #77786f; line-height: 1.6; }
        .message { margin-bottom: 17px; padding: 12px 14px; border-radius: 9px; font-size: 14px; }
        .error { background: #fff0ef; color: #9c2e28; }
        .success { background: #edf8ef; color: #27623b; }
        .field { margin-bottom: 14px; }
        label { display: block; margin-bottom: 7px; font-size: 13px; font-weight: 700; }
        input { width: 100%; min-height: 45px; padding: 11px 13px; border: 1px solid #deded7; border-radius: 9px; background: #fff; color: #24261f; font-size: 14px; }
        input:focus { outline: 2px solid #c1a977; outline-offset: 1px; }
        .submit, .browse { display: flex; width: 100%; min-height: 48px; align-items: center; justify-content: center; border: 0; border-radius: 9px; font-size: 14px; font-weight: 700; text-decoration: none; cursor: pointer; }
        .submit { margin-top: 5px; background: #252a23; color: #fff; }
        .submit:hover { background: #41483d; }
        .browse { margin-top: 11px; border: 1px solid #deded7; background: #fff; color: #35382f; }
        .browse:hover { background: #f7f6f2; }
        .switch { margin-top: 23px; color: #77786f; font-size: 14px; text-align: center; }
        .switch a { color: #786443; font-weight: 700; text-decoration: none; }
        @media (max-width: 720px) { body { padding: 12px; } .auth-shell { grid-template-columns: 1fr; } .auth-story { min-height: 230px; gap: 28px; padding: 28px; } .story-copy h1 { font-size: 39px; } .story-foot { display: none; } .auth-panel { padding: 32px 26px; } }
    </style>
</head>
<body>
    <main class="auth-shell">
        <section class="auth-story">
            <a class="brand" href="guest/dashboard.php">Stay<span>Scape.</span></a>
            <div class="story-copy">
                <div class="eyebrow">YOUR NEXT STAY STARTS HERE</div>
                <h1>Arrive curious. Leave feeling at home.</h1>
                <p>Create a guest account to book your stay, keep track of reservations, and reach our team privately if you need help.</p>
            </div>
            <div class="story-foot">Your details are used to manage your guest account and bookings.</div>
        </section>
        <section class="auth-panel">
            <div class="auth-form">
                <h2>Create your account</h2>
                <p class="subtitle">Guest registration only. Admin access is managed separately.</p>
                <?php if ($error !== ''): ?><div class="message error" role="alert"><?= e($error) ?></div><?php endif; ?>
                <?php if ($success !== ''): ?><div class="message success" role="status"><?= e($success) ?></div><?php endif; ?>
                <form method="post" action="">
                    <div class="field"><label for="full_name">Full name</label><input id="full_name" type="text" name="full_name" maxlength="150" autocomplete="name" value="<?= e($fullName) ?>" required></div>
                    <div class="field"><label for="email">Email address</label><input id="email" type="email" name="email" maxlength="150" autocomplete="email" value="<?= e($email) ?>" required></div>
                    <div class="field"><label for="phone">Phone number</label><input id="phone" type="tel" name="phone" maxlength="30" autocomplete="tel" value="<?= e($phone) ?>" required></div>
                    <div class="field"><label for="password">Password</label><input id="password" type="password" name="password" minlength="8" autocomplete="new-password" required></div>
                    <div class="field"><label for="confirm_password">Confirm password</label><input id="confirm_password" type="password" name="confirm_password" minlength="8" autocomplete="new-password" required></div>
                    <button class="submit" type="submit">Create guest account</button>
                </form>
                <a class="browse" href="guest/dashboard.php">Continue browsing</a>
                <p class="switch">Already have an account? <a href="login.php">Log in</a></p>
            </div>
        </section>
    </main>
</body>
</html>
=======

<?php

require_once __DIR__ . '/classes/Auth.php';

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $fullName = trim($_POST['full_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';
    $role = $_POST['role'] ?? '';

    if (
        empty($fullName) ||
        empty($email) ||
        empty($phone) ||
        empty($password) ||
        empty($confirmPassword) ||
        empty($role)
    ) {
        $error = 'Please complete all fields.';

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';

    } elseif (strlen($password) < 8) {
        $error = 'Password must be at least 8 characters.';

    } elseif ($password !== $confirmPassword) {
        $error = 'Passwords do not match.';

    } elseif (!in_array($role, ['guest', 'owner'], true)) {
        $error = 'Invalid account type.';

    } else {

        try {

            $auth = new Auth();

            $registered = $auth->register(
                $fullName,
                $email,
                $password,
                $phone,
                $role
            );

            if ($registered) {
                $success = 'Registration successful! You can now log in.';
            } else {
                $error = 'Email already exists or registration failed.';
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

    <title>Create Account | Hotel Manager</title>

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

        .register-container {
            background: white;
            width: 100%;
            max-width: 450px;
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
            margin-bottom: 16px;
        }

        label {
            display: block;
            margin-bottom: 7px;
            font-weight: bold;
            color: #333;
        }

        input, select {
            width: 100%;
            padding: 12px;
            border: 1px solid #ddd;
            border-radius: 8px;
            font-size: 14px;
        }

        input:focus, select:focus {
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

        .message {
            padding: 12px;
            border-radius: 8px;
            margin-bottom: 18px;
            text-align: center;
        }

        .error {
            background: #ffe5e5;
            color: #b00020;
        }

        .success {
            background: #e4f7e9;
            color: #187a35;
        }

        .login-link {
            text-align: center;
            margin-top: 20px;
            color: #666;
        }

        .login-link a {
            color: #252d40;
            text-decoration: none;
            font-weight: bold;
        }
    </style>

</head>

<body>

    <div class="register-container">

        <h1>Create Account</h1>

        <p class="subtitle">
            Join us and discover your next stay.
        </p>

        <?php if ($error): ?>
            <div class="message error">
                <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <?php if ($success): ?>
            <div class="message success">
                <?= htmlspecialchars($success) ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="">

            <div class="form-group">
                <label>Full Name</label>
                <input
                    type="text"
                    name="full_name"
                    placeholder="Enter your full name"
                    required
                >
            </div>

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
                <label>Phone Number</label>
                <input
                    type="tel"
                    name="phone"
                    placeholder="Enter your phone number"
                    required
                >
            </div>

            <div class="form-group">
                <label>Password</label>
                <input
                    type="password"
                    name="password"
                    placeholder="Minimum 8 characters"
                    minlength="8"
                    required
                >
            </div>

            <div class="form-group">
                <label>Confirm Password</label>
                <input
                    type="password"
                    name="confirm_password"
                    placeholder="Confirm your password"
                    required
                >
            </div>

            <div class="form-group">
                <label>Account Type</label>

                <select name="role" required>
                    <option value="">Select account type</option>
                    <option value="guest">Guest</option>
                    <option value="owner">Property Owner</option>
                </select>

            </div>

            <button type="submit">
                Create Account
            </button>

        </form>

        <p class="login-link">
            Already have an account?
            <a href="login.php">Log in</a>
        </p>

    </div>

</body>
</html>
>>>>>>> ff4a8b4c497e59c6c5fac6925094ce196f914a17

<?php
/**
 * Registration: POST only, CSRF protected. Always creates a Voter (role = 1).
 * Group admin accounts must be created by the system administrator.
 */
declare(strict_types=1);
require_once __DIR__ . '/../src/bootstrap.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    redirect_to('../register.php');
}

$keepOld = static function (): void {
    $_SESSION['old_register'] = [
        'name' => (string) ($_POST['name'] ?? ''),
        'mobile' => (string) ($_POST['mobile'] ?? ''),
        'email' => (string) ($_POST['email'] ?? ''),
        'address' => (string) ($_POST['address'] ?? ''),
    ];
};

$fail = static function (string $message) use ($keepOld): never {
    $keepOld();
    flash_set('error', $message);
    redirect_to('../register.php');
};

csrf_verify(false);

// Do not trust the role field. Every self-registration is a Voter.
$name = trim((string) ($_POST['name'] ?? ''));
$mobile = trim((string) ($_POST['mobile'] ?? ''));
$email = strtolower(trim((string) ($_POST['email'] ?? '')));
$password = (string) ($_POST['password'] ?? '');
$cpassword = (string) ($_POST['cpassword'] ?? '');
$address = trim((string) ($_POST['address'] ?? ''));

if ($name === '' || $mobile === '' || $email === '' || $password === '') {
    $fail('All required fields must be filled.');
}
if (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
    $fail('Name must be between 2 and 100 characters.');
}
if (!preg_match('/^[0-9]{10}$/', $mobile)) {
    $fail('Enter a valid 10-digit mobile number.');
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
    $fail('Enter a valid email address.');
}
if (strlen($password) < 8) {
    $fail('Password must be at least 8 characters.');
}
if (strlen($password) > 72) {
    $fail('Password must be 72 characters or fewer.');
}
if ($password !== $cpassword) {
    $fail('Password and confirm password do not match.');
}
if (mb_strlen($address) > 255) {
    $fail('Address is too long.');
}
if (!rate_limit_allow('register:' . client_ip(), 10, 3600)) {
    $fail('Too many registrations from this network. Please try again later.');
}

// Duplicate checks
$chk = db_query('SELECT id FROM users WHERE mobile = ? OR email = ? LIMIT 1', 'ss', [$mobile, $email]);
if ($chk->get_result()->fetch_assoc()) {
    $fail('This mobile number or email is already registered.');
}

try {
    $photo = upload_image('photo') ?? 'default.png';
} catch (RuntimeException $e) {
    $fail($e->getMessage());
}

$hashed = password_hash($password, PASSWORD_DEFAULT);

try {
    db_query(
        'INSERT INTO users (name, mobile, email, password, address, photo, role, status)
         VALUES (?, ?, ?, ?, ?, ?, 1, 0)',
        'ssssss',
        [$name, $mobile, $email, $hashed, $address, $photo]
    );
} catch (mysqli_sql_exception $e) {
    if ((int) $e->getCode() === 1062) {
        $fail('This mobile number or email is already registered.');
    }
    app_log('register', 'Insert failed: ' . $e->getMessage());
    $fail('Registration failed. Please try again.');
}

unset($_SESSION['old_register']);
flash_set('success', 'Registration successful! Your account is waiting for approval. You can sign in after an admin approves it.');
redirect_to('../index.php');

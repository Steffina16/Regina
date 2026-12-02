<?php
require_once __DIR__ . '/../includes/layout.php';

if (current_user()) redirect('index.php');

$error = '';
$login = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $login    = trim((string)($_POST['username'] ?? ''));
    $password = (string)($_POST['password'] ?? '');          // not trimmed: spaces can be part of a password

    // simple brute-force brake: 8 wrong tries → wait 5 minutes
    $tries = $_SESSION['login_fail'] ?? ['n' => 0, 't' => 0];
    if ($tries['n'] >= 8 && time() - $tries['t'] < 300) {
        $error = 'Too many attempts. Please wait a few minutes and try again.';
    } elseif ($login === '' || $password === '') {
        $error = 'Please enter your username (or email) and password.';
    } else {
        $st = db()->prepare('SELECT id, username, password FROM users WHERE username = ? OR email = ? LIMIT 1');
        $st->execute([$login, $login]);
        $u = $st->fetch();
        if ($u && password_verify($password, $u['password'])) {
            session_regenerate_id(true);
            $_SESSION['user_id']  = (int)$u['id'];
            $_SESSION['username'] = $u['username'];
            unset($_SESSION['login_fail']);
            if (password_needs_rehash($u['password'], PASSWORD_DEFAULT)) {
                db()->prepare('UPDATE users SET password = ? WHERE id = ?')->execute([password_hash($password, PASSWORD_DEFAULT), $u['id']]);
            }
            $next = $_SESSION['after_login'] ?? '';
            unset($_SESSION['after_login']);
            flash('Welcome back, ' . $u['username'] . ' 💕');
            if ($next && $next[0] === '/' && strpos($next, '//') !== 0) { header('Location: ' . $next); exit; }
            redirect('index.php');
        }
        $_SESSION['login_fail'] = ['n' => $tries['n'] + 1, 't' => time()];
        $error = 'Wrong username/email or password.';
    }
}

page_start('Log in', ['bare' => true, 'main_class' => 'auth']);
?>
<div class="auth-card card">
  <a class="auth-brand" href="<?= e(url('index.php')) ?>"><i class="fa-solid fa-heart"></i> <?= e(cfg('site_name')) ?></a>
  <h1>Hello, love 🤍</h1>
  <p class="muted">Log in to see posts and save your favorite photos.</p>

  <?php if (isset($_GET['signup'])): ?><div class="alert alert-success">Account created! You can log in now.</div><?php endif; ?>
  <?php if ($error): ?><div class="alert alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>

  <form method="post" class="form" novalidate>
    <?= csrf_field() ?>
    <label class="field">
      <span>Username or email</span>
      <input type="text" name="username" value="<?= e($login) ?>" autocomplete="username" autocapitalize="none" required autofocus>
    </label>
    <label class="field">
      <span>Password</span>
      <span class="pw-wrap">
        <input type="password" name="password" autocomplete="current-password" required>
        <button type="button" class="pw-toggle" aria-label="Show password"><i class="fa-regular fa-eye"></i></button>
      </span>
    </label>
    <button type="submit" class="btn btn-accent btn-block btn-lg">Log in</button>
  </form>

  <?php if (cfg('allow_signup', true)): ?>
    <p class="auth-alt">No account yet? <a href="<?= e(url('login/signup.php')) ?>">Create one</a></p>
  <?php endif; ?>
  <p class="auth-alt"><a href="<?= e(url('index.php')) ?>"><i class="fa-solid fa-arrow-left"></i> Back to the site</a></p>
</div>
<?php page_end(['bare' => true]); ?>

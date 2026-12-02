<?php
require_once __DIR__ . '/../includes/layout.php';

if (current_user()) redirect('index.php');
if (!cfg('allow_signup', true)) {
    flash('New accounts are closed right now.', 'info');
    redirect('login/login.php');
}

$errors = [];
$username = trim((string)($_POST['username'] ?? ''));
$email    = trim((string)($_POST['email'] ?? ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $password = (string)($_POST['password'] ?? '');
    $confirm  = (string)($_POST['confirm_password'] ?? '');

    if (!preg_match('/^[\p{L}\p{N}_.-]{3,30}$/u', $username)) $errors['username'] = '3–30 characters: letters, numbers, dot, dash or underscore.';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100) $errors['email'] = 'Please enter a valid email address.';
    if (!preg_match('/^(?=.*[A-Z])(?=.*\d).{8,}$/', $password)) $errors['password'] = 'At least 8 characters, with 1 uppercase letter and 1 number.';
    if ($password !== $confirm) $errors['confirm_password'] = 'Passwords do not match.';

    if (!$errors) {
        $st = db()->prepare('SELECT username, email FROM users WHERE username = ? OR email = ?');
        $st->execute([$username, $email]);
        foreach ($st->fetchAll() as $row) {
            if (strcasecmp($row['username'], $username) === 0) $errors['username'] = 'That username is taken.';
            if (strcasecmp($row['email'], $email) === 0) $errors['email'] = 'That email already has an account.';
        }
    }

    if (!$errors) {
        try {
            db()->prepare('INSERT INTO users (username, email, password, avatar) VALUES (?, ?, ?, ?)')
                ->execute([$username, $email, password_hash($password, PASSWORD_DEFAULT), 'albums/avatar/default.png']);
            header('Location: ' . url('login/login.php?signup=1'));
            exit;
        } catch (PDOException $e) {
            $errors['form'] = 'Could not create the account. Please try again.';
        }
    }
}

function field_error(array $errors, string $k): string
{
    return isset($errors[$k]) ? '<small class="field-error">' . e($errors[$k]) . '</small>' : '<small class="field-error"></small>';
}

page_start('Create account', ['bare' => true, 'main_class' => 'auth']);
?>
<div class="auth-card card">
  <a class="auth-brand" href="<?= e(url('index.php')) ?>"><i class="fa-solid fa-heart"></i> <?= e(cfg('site_name')) ?></a>
  <h1>Welcome, love 🤍</h1>
  <p class="muted">Create your account to save memories.</p>

  <?php if (!empty($errors['form'])): ?><div class="alert alert-error"><?= e($errors['form']) ?></div><?php endif; ?>

  <form method="post" class="form" id="signupForm" novalidate>
    <?= csrf_field() ?>
    <label class="field<?= isset($errors['username']) ? ' has-error' : '' ?>">
      <span>Username</span>
      <input type="text" name="username" value="<?= e($username) ?>" autocomplete="username" autocapitalize="none" maxlength="30" required>
      <?= field_error($errors, 'username') ?>
    </label>
    <label class="field<?= isset($errors['email']) ? ' has-error' : '' ?>">
      <span>Email</span>
      <input type="email" name="email" value="<?= e($email) ?>" autocomplete="email" required>
      <?= field_error($errors, 'email') ?>
    </label>
    <label class="field<?= isset($errors['password']) ? ' has-error' : '' ?>">
      <span>Password</span>
      <span class="pw-wrap">
        <input type="password" name="password" autocomplete="new-password" required>
        <button type="button" class="pw-toggle" aria-label="Show password"><i class="fa-regular fa-eye"></i></button>
      </span>
      <?= field_error($errors, 'password') ?: '' ?>
      <small class="hint">8+ characters, 1 uppercase, 1 number</small>
    </label>
    <label class="field<?= isset($errors['confirm_password']) ? ' has-error' : '' ?>">
      <span>Confirm password</span>
      <input type="password" name="confirm_password" autocomplete="new-password" required>
      <?= field_error($errors, 'confirm_password') ?>
    </label>
    <button type="submit" class="btn btn-accent btn-block btn-lg">Create account</button>
  </form>

  <p class="auth-alt">Already have an account? <a href="<?= e(url('login/login.php')) ?>">Log in</a></p>
</div>
<?php page_end(['bare' => true, 'inline' => <<<'JS'
<script>
(function(){
  var f=document.getElementById('signupForm');
  var rules={
    username:function(v){return /^[\p{L}\p{N}_.-]{3,30}$/u.test(v)?'':'3–30 characters: letters, numbers, dot, dash or underscore.';},
    email:function(v){return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v)?'':'Please enter a valid email address.';},
    password:function(v){return /^(?=.*[A-Z])(?=.*\d).{8,}$/.test(v)?'':'At least 8 characters, with 1 uppercase letter and 1 number.';},
    confirm_password:function(v){return v===f.password.value?'':'Passwords do not match.';}
  };
  function check(name){
    var el=f[name], msg=rules[name](el.value), box=el.closest('.field');
    box.classList.toggle('has-error',!!msg); box.querySelector('.field-error').textContent=msg; return !msg;
  }
  Object.keys(rules).forEach(function(n){ f[n].addEventListener('blur',function(){ if(f[n].value) check(n); }); f[n].addEventListener('input',function(){ if(f[n].closest('.field').classList.contains('has-error')) check(n); }); });
  f.addEventListener('submit',function(e){ var ok=Object.keys(rules).map(check).every(Boolean); if(!ok){e.preventDefault(); f.querySelector('.has-error input').focus();} });
})();
</script>
JS]); ?>

<?php
require_once __DIR__ . '/../includes/layout.php';
$user = require_login();

$errors = [];
$email = $user['email'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $email   = trim((string)($_POST['email'] ?? ''));
    $current = (string)($_POST['current_password'] ?? '');
    $newPw   = (string)($_POST['new_password'] ?? '');
    $newPw2  = (string)($_POST['new_password2'] ?? '');
    $avatar  = $user['avatar'];

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address.';
    } elseif (strcasecmp($email, $user['email']) !== 0) {
        $st = db()->prepare('SELECT 1 FROM users WHERE email = ? AND id <> ?');
        $st->execute([$email, $user['id']]);
        if ($st->fetchColumn()) $errors[] = 'That email is already used by another account.';
    }

    // ---- new avatar ----
    if (!$errors && !empty($_FILES['avatar']['name'])) {
        $f = $_FILES['avatar'];
        if ($f['error'] !== UPLOAD_ERR_OK) {
            $errors[] = upload_error_text((int)$f['error']);
        } else {
            $mime = detect_mime($f['tmp_name']);
            if (!in_array($mime, ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], true)) {
                $errors[] = 'Avatar must be a JPG, PNG, GIF or WebP image.';
            } else {
                $dir = 'albums/avatar';
                if (!is_dir(fs($dir))) mkdir(fs($dir), 0755, true);
                $name = uniqid('', true);
                $name = str_replace('.', '', $name);
                $saved = null;
                if ($mime !== 'image/webp' && $mime !== 'image/gif' && gd_webp_supported()) {
                    $im = gd_load($f['tmp_name']);
                    if ($im) {
                        $fit = gd_fit($im, 512);
                        if (gd_save_webp($fit, fs("$dir/$name.webp"), 85)) $saved = "$dir/$name.webp";
                    }
                }
                if (!$saved) {
                    $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'][$mime];
                    if (move_uploaded_file($f['tmp_name'], fs("$dir/$name.$ext"))) $saved = "$dir/$name.$ext";
                }
                if ($saved) {
                    $old = normalize_path((string)$user['avatar']);
                    if ($old && starts_with($old, 'albums/avatar/') && strpos($old, 'default') === false && is_file(fs($old))) @unlink(fs($old));
                    $avatar = $saved;
                } else {
                    $errors[] = 'Could not save the picture. Please try again.';
                }
            }
        }
    }

    // ---- password change (optional) ----
    $hash = null;
    if (!$errors && ($newPw !== '' || $newPw2 !== '')) {
        $st = db()->prepare('SELECT password FROM users WHERE id = ?');
        $st->execute([$user['id']]);
        if (!password_verify($current, (string)$st->fetchColumn())) $errors[] = 'Your current password is not correct.';
        elseif (!preg_match('/^(?=.*[A-Z])(?=.*\d).{8,}$/', $newPw)) $errors[] = 'New password needs 8+ characters, 1 uppercase letter and 1 number.';
        elseif ($newPw !== $newPw2) $errors[] = 'New passwords do not match.';
        else $hash = password_hash($newPw, PASSWORD_DEFAULT);
    }

    if (!$errors) {
        db()->prepare('UPDATE users SET email = ?, avatar = ? WHERE id = ?')->execute([$email, $avatar, $user['id']]);
        if ($hash) db()->prepare('UPDATE users SET password = ? WHERE id = ?')->execute([$hash, $user['id']]);
        flash($hash ? 'Profile and password updated ✨' : 'Profile updated ✨');
        redirect('login/profile.php');
    }
}

page_start('Edit profile', ['page' => 'profile']);
?>
<div class="narrow">
  <div class="page-head">
    <a class="back" href="<?= e(url('login/profile.php')) ?>"><i class="fa-solid fa-arrow-left"></i> Profile</a>
    <h1 class="page-title">Edit profile</h1>
  </div>

  <?php foreach ($errors as $err): ?><div class="alert alert-error"><?= e($err) ?></div><?php endforeach; ?>

  <form method="post" enctype="multipart/form-data" class="form card form-card" id="profileForm">
    <?= csrf_field() ?>
    <div class="avatar-edit">
      <span id="avatarPreview"><?= avatar_html($user, 'avatar avatar-xl') ?></span>
      <label class="btn btn-ghost btn-sm">
        <i class="fa-solid fa-camera"></i> Change photo
        <input type="file" name="avatar" id="avatarInput" accept="image/*" hidden>
      </label>
    </div>

    <label class="field">
      <span>Username</span>
      <input type="text" value="<?= e($user['username']) ?>" disabled>
    </label>
    <label class="field">
      <span>Email</span>
      <input type="email" name="email" value="<?= e($email) ?>" required>
    </label>

    <details class="pw-change">
      <summary><i class="fa-solid fa-key"></i> Change password</summary>
      <label class="field"><span>Current password</span><input type="password" name="current_password" autocomplete="current-password"></label>
      <label class="field"><span>New password</span><input type="password" name="new_password" autocomplete="new-password"><small class="hint">8+ characters, 1 uppercase, 1 number</small></label>
      <label class="field"><span>Repeat new password</span><input type="password" name="new_password2" autocomplete="new-password"></label>
    </details>

    <button type="submit" class="btn btn-accent btn-block btn-lg" id="profileSave">Save changes</button>
  </form>
</div>
<?php page_end(['scripts' => ['assets/imagetools.js'], 'inline' => <<<'JS'
<script>
(function(){
  var input=document.getElementById('avatarInput'), prev=document.getElementById('avatarPreview'), save=document.getElementById('profileSave');
  input.addEventListener('change', async function(){
    var file=input.files[0]; if(!file) return;
    save.disabled=true; save.textContent='Preparing photo…';
    try{
      var out=await ImageTools.process(file,{maxSize:512,thumb:false});
      if(out && window.DataTransfer){
        var dt=new DataTransfer(); dt.items.add(new File([out.full],'avatar.'+out.ext,{type:out.full.type})); input.files=dt.files;
      }
      prev.innerHTML='<img class="avatar avatar-xl" alt="New photo" src="'+URL.createObjectURL(out?out.full:file)+'">';
    }catch(e){ prev.innerHTML='<img class="avatar avatar-xl" alt="New photo" src="'+URL.createObjectURL(file)+'">'; }
    save.disabled=false; save.textContent='Save changes';
  });
})();
</script>
JS]); ?>

<?php
require_once __DIR__ . '/includes/system_auth.php';
require_once __DIR__ . '/includes/profile_helper.php';
require_once __DIR__ . '/db.php';
requireLogin();

$userId = userId();
$role   = userRole();

// Fetch current user
$user = $pdo->prepare("SELECT * FROM users WHERE id=?");
$user->execute([$userId]); $user = $user->fetch();

$success = ''; $error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfValidate($pdo);

    // Handle profile pic upload
    if (!empty($_FILES['profile_pic']['name'])) {
        $result = handleProfileUpload($_FILES['profile_pic'], $userId);
        if ($result['success']) {
            // Delete old pic
            deleteProfilePic($user['profile_pic']);
            // Save new filename
            $pdo->prepare("UPDATE users SET profile_pic=? WHERE id=?")
                ->execute([$result['filename'], $userId]);
            $_SESSION['profile_pic'] = $result['filename'];
            $success = 'Profile picture updated!';
            // Refresh user data
            $user = $pdo->prepare("SELECT * FROM users WHERE id=?");
            $user->execute([$userId]); $user = $user->fetch();
        } else {
            $error = $result['error'];
        }
    }

    // Handle name update
    if (!empty($_POST['name'])) {
        $newName = trim($_POST['name']);
        if ($newName !== $user['name']) {
            $pdo->prepare("UPDATE users SET name=? WHERE id=?")->execute([$newName, $userId]);
            $_SESSION['name'] = $newName;
            $success = 'Profile updated successfully!';
            $user['name'] = $newName;
        }
    }

    // Handle password change
    if (!empty($_POST['current_password'])) {
        $currentPw = $_POST['current_password'];
        $newPw     = $_POST['new_password'] ?? '';
        $confirmPw = $_POST['confirm_password'] ?? '';

        if (!password_verify($currentPw, $user['password'])) {
            $error = 'Current password is incorrect.';
        } elseif (strlen($newPw) < 6) {
            $error = 'New password must be at least 6 characters.';
        } elseif ($newPw !== $confirmPw) {
            $error = 'New passwords do not match.';
        } else {
            $pdo->prepare("UPDATE users SET password=? WHERE id=?")
                ->execute([password_hash($newPw, PASSWORD_DEFAULT), $userId]);
            logAction($pdo, 'Changed password');
            logSecurityEvent($pdo, 'password_changed', $userId, $user['email'], 'Password changed from profile');
            $success = 'Password changed successfully!';
        }
    }
}

// Set page vars for header
$pageTitle  = 'My Profile';
$activePage = 'profile';

// Include the right header based on role
require_once __DIR__ . "/{$role}/{$role}_header.php";
?>

<div style="max-width:700px;margin:0 auto">

    <?php if ($success): ?>
        <div class="alert alert-success"><i class="fas fa-check-circle"></i> <?= htmlspecialchars($success) ?></div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <!-- Profile Card -->
    <div class="card" style="margin-bottom:20px">
        <div style="background:linear-gradient(135deg,var(--navy),var(--navy-mid));padding:32px;border-radius:12px 12px 0 0;text-align:center;position:relative">
            <!-- Current Avatar -->
            <div style="position:relative;display:inline-block;margin-bottom:14px">
                <?php if ($user['profile_pic'] && file_exists(__DIR__.'/assets/uploads/profiles/'.$user['profile_pic'])): ?>
                    <img src="assets/uploads/profiles/<?= htmlspecialchars($user['profile_pic']) ?>"
                         id="avatarPreview"
                         style="width:100px;height:100px;border-radius:50%;object-fit:cover;border:4px solid var(--sky);box-shadow:0 4px 20px rgba(0,0,0,.3)">
                <?php else: ?>
                    <div id="avatarPreview" style="width:100px;height:100px;border-radius:50%;background:var(--sky);display:flex;align-items:center;justify-content:center;font-size:36px;font-weight:800;color:var(--navy);border:4px solid rgba(255,255,255,.2);box-shadow:0 4px 20px rgba(0,0,0,.3);margin:0 auto">
                        <?= strtoupper(substr($user['name'],0,2)) ?>
                    </div>
                <?php endif; ?>

                <!-- Upload trigger -->
                <label for="picInput" style="position:absolute;bottom:2px;right:2px;width:30px;height:30px;background:var(--sky);border-radius:50%;display:flex;align-items:center;justify-content:center;cursor:pointer;box-shadow:0 2px 8px rgba(0,0,0,.3)">
                    <i class="fas fa-camera" style="font-size:13px;color:var(--navy)"></i>
                </label>
            </div>

            <div style="font-family:'Space Grotesk',sans-serif;font-size:22px;font-weight:700;color:white"><?= htmlspecialchars($user['name']) ?></div>
            <div style="font-size:13px;color:rgba(255,255,255,.55);margin-top:4px"><?= htmlspecialchars($user['email']) ?></div>
            <span class="badge badge-<?= $role==='admin'?'sky':($role==='teacher'?'sky':'present') ?>" style="margin-top:8px;display:inline-flex"><?= ucfirst($role) ?></span>
        </div>

        <!-- Upload Form (hidden, auto-submits on file select) -->
        <form method="POST" enctype="multipart/form-data" id="picForm" style="display:none">
            <?= csrfField() ?>
            <input type="file" name="profile_pic" id="picInput" accept="image/*" onchange="previewAndUpload(this)">
        </form>

        <div class="card-body">
            <!-- Update Name -->
            <form method="POST">
                <?= csrfField() ?>
                <div style="display:grid;grid-template-columns:1fr auto;gap:10px;align-items:end">
                    <div class="form-group" style="margin:0">
                        <label class="form-label">Full Name</label>
                        <input type="text" name="name" class="form-control"
                               value="<?= htmlspecialchars($user['name']) ?>" required>
                    </div>
                    <button type="submit" class="btn btn-navy" style="margin-bottom:0"><i class="fas fa-save"></i> Update</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Change Password -->
    <div class="card">
        <div class="card-header">
            <div class="card-title"><i class="fas fa-lock" style="color:var(--sky)"></i> Change Password</div>
        </div>
        <div class="card-body">
            <form method="POST">
                <?= csrfField() ?>
                <div class="form-group">
                    <label class="form-label">Current Password</label>
                    <input type="password" name="current_password" class="form-control" placeholder="Enter current password">
                </div>
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:14px">
                    <div class="form-group">
                        <label class="form-label">New Password</label>
                        <input type="password" name="new_password" class="form-control" placeholder="Minimum 6 characters">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Confirm New Password</label>
                        <input type="password" name="confirm_password" class="form-control" placeholder="Re-enter new password">
                    </div>
                </div>
                <button type="submit" class="btn btn-navy"><i class="fas fa-key"></i> Change Password</button>
            </form>
        </div>
    </div>
</div>

<script>
function previewAndUpload(input) {
    if (input.files && input.files[0]) {
        const reader = new FileReader();
        reader.onload = function(e) {
            const preview = document.getElementById('avatarPreview');
            if (preview.tagName === 'IMG') {
                preview.src = e.target.result;
            } else {
                // Replace div with img
                const img = document.createElement('img');
                img.id = 'avatarPreview';
                img.src = e.target.result;
                img.style.cssText = 'width:100px;height:100px;border-radius:50%;object-fit:cover;border:4px solid var(--sky);box-shadow:0 4px 20px rgba(0,0,0,.3)';
                preview.parentNode.replaceChild(img, preview);
            }
        };
        reader.readAsDataURL(input.files[0]);
        // Auto-submit
        document.getElementById('picForm').submit();
    }
}
</script>

<?php require_once __DIR__ . '/includes/system_footer.php'; ?>

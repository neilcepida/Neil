<?php
require_once __DIR__ . '/includes/system_auth.php';
require_once __DIR__ . '/db.php';

if (isLoggedIn()) {
    $role = userRole();
    header("Location: {$role}/{$role}_dashboard.php");
    exit;
}

/* ── reCAPTCHA v3 ── */
define('RECAPTCHA_SITE_KEY',   '6LdaUKAsAAAAAPSaXIvrwT1OMuIAisKxqC99aJsP');
define('RECAPTCHA_SECRET_KEY', '6LdaUKAsAAAAF29jafSw4c77fBGSZ5HPeSewsev');
define('RECAPTCHA_MIN_SCORE',  0.5);

function verifyRecaptcha(string $token): array {
    // Bypass reCAPTCHA on localhost/development
    $host = $_SERVER['HTTP_HOST'] ?? '';
    if (in_array($host, ['localhost', '127.0.0.1', '::1']) ||
        str_starts_with($host, 'localhost:')) {
        return ['success' => true, 'score' => 1.0];
    }

    if (empty($token)) return ['success' => false, 'score' => 0];

    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL            => 'https://www.google.com/recaptcha/api/siteverify',
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => http_build_query([
            'secret'   => RECAPTCHA_SECRET_KEY,
            'response' => $token,
            'remoteip' => getClientIP(),
        ]),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 10,
        CURLOPT_SSL_VERIFYPEER => false,
    ]);
    $res = curl_exec($ch);
    $err = curl_error($ch);
    curl_close($ch);

    // If curl fails, allow login (don't block users due to network issues)
    if ($err || !$res) return ['success' => true, 'score' => 1];

    $data = json_decode($res, true);
    return [
        'success' => ($data['success'] ?? false) && ($data['score'] ?? 0) >= RECAPTCHA_MIN_SCORE,
        'score'   => $data['score'] ?? 0,
    ];
}

$error        = '';
$lockoutSecs  = 0;
$attemptsLeft = SA_MAX_ATTEMPTS;

$timeoutMsg = '';
if (!empty($_SESSION['timeout_msg'])) {
    $timeoutMsg = $_SESSION['timeout_msg'];
    unset($_SESSION['timeout_msg']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfValidate($pdo);

    $email    = trim($_POST['email']    ?? '');
    $password = $_POST['password']      ?? '';
    $rcToken  = $_POST['g-recaptcha-response'] ?? '';

    if (!$email || !$password) {
        $error = 'Please fill in all fields.';
    } else {
        /* 1. reCAPTCHA check */
        $rc = verifyRecaptcha($rcToken);
        if (!$rc['success']) {
            $error = 'Security check failed. Please try again.';
            logSecurityEvent($pdo, 'login_failed', null, $email,
                "reCAPTCHA failed | Score: {$rc['score']} | IP: " . getClientIP());
        } else {
            /* 2. Lockout check */
            $lockoutSecs = getLockoutSeconds($pdo, $email);
            if ($lockoutSecs > 0) {
                $mins  = ceil($lockoutSecs / 60);
                $error = "Account locked. Try again in <strong>{$mins} minute" . ($mins > 1 ? 's' : '') . "</strong>.";
                logSecurityEvent($pdo, 'login_failed', null, $email, "Blocked — locked | IP: " . getClientIP());
            } else {
                /* 3. Verify credentials */
                $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ?");
                $stmt->execute([$email]);
                $user = $stmt->fetch();

                if ($user && password_verify($password, $user['password'])) {
                    /* ✅ SUCCESS */
                    recordLoginAttempt($pdo, $email, true);
                    clearLoginAttempts($pdo, $email);
                    session_regenerate_id(true);

                    $_SESSION['user_id']       = $user['id'];
                    $_SESSION['name']          = $user['name'];
                    $_SESSION['role']          = $user['role'];
                    $_SESSION['last_activity'] = time();
                    $_SESSION['login_ip']      = getClientIP();

                    logAction($pdo, 'Logged in');
                    logSecurityEvent($pdo, 'login_success', $user['id'], $email,
                        "Role: {$user['role']} | Score: {$rc['score']} | IP: " . getClientIP());

                    header("Location: {$user['role']}/{$user['role']}_dashboard.php");
                    exit;
                } else {
                    /* ❌ FAILED */
                    recordLoginAttempt($pdo, $email, false);
                    logSecurityEvent($pdo, 'login_failed', null, $email,
                        "Wrong password | IP: " . getClientIP());

                    $failures     = countRecentFailures($pdo, $email);
                    $attemptsLeft = max(0, SA_MAX_ATTEMPTS - $failures);

                    if ($failures >= SA_MAX_ATTEMPTS) {
                        lockAccount($pdo, $email);
                        $lockoutSecs  = SA_LOCKOUT_MINUTES * 60;
                        $attemptsLeft = 0;
                        $error = "Too many failed attempts. Account locked for <strong>" . SA_LOCKOUT_MINUTES . " minutes</strong>.";
                    } else {
                        $error = "Invalid email or password. <strong>{$attemptsLeft} attempt" . ($attemptsLeft != 1 ? 's' : '') . "</strong> remaining.";
                    }
                }
            }
        }
    }
}

$failures = 0;
if (!empty($_POST['email']) && $lockoutSecs === 0) {
    try { $failures = countRecentFailures($pdo, trim($_POST['email'])); } catch(Exception $e){}
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login — SmartAttend | NLIS</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@300;400;500;600;700&family=Space+Grotesk:wght@500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        :root{--navy:#10367D;--navyd:#0b2558;--sky:#A5CE00;--skyd:#8aad00;--white:#fff}
        *,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
        body{font-family:'DM Sans',sans-serif;min-height:100vh;display:flex;background:#0f2d6e;align-items:center;justify-content:center;padding:20px;overflow:hidden;position:relative}
        body::before{content:'';position:fixed;width:500px;height:500px;background:radial-gradient(circle,rgba(165,206,0,.18) 0%,transparent 70%);top:-120px;right:-120px;pointer-events:none}
        body::after{content:'';position:fixed;width:400px;height:400px;background:radial-gradient(circle,rgba(255,255,255,.05) 0%,transparent 70%);bottom:-100px;left:-80px;pointer-events:none}
        .card{display:flex;width:100%;max-width:920px;min-height:540px;border-radius:28px;overflow:hidden;box-shadow:0 40px 100px rgba(0,0,0,.45);position:relative;z-index:1}

        /* LEFT */
        .left{position:relative;width:46%;flex-shrink:0;background:#fff;display:flex;align-items:center;justify-content:center;overflow:hidden}
        .blob-bg{position:absolute;inset:0;width:100%;height:100%}
        .school-info{position:relative;z-index:2;text-align:center;padding:20px 30px}
        .logo-wrap{width:150px;height:150px;margin:0 auto 18px;perspective:600px}
        .logo-img{
            width:150px;height:150px;border-radius:50%;object-fit:cover;
            box-shadow:0 0 0 6px rgba(16,54,125,.08),0 8px 32px rgba(16,54,125,.18);
            display:block;
            animation:spinSide 3s ease-in-out infinite;
            transform-style:preserve-3d;
        }
        @keyframes spinSide{
            0%  {transform:rotateY(0deg);  box-shadow:0 0 0 6px rgba(16,54,125,.08),0 8px 32px rgba(16,54,125,.18)}
            25% {transform:rotateY(90deg); box-shadow:0 0 0 2px rgba(16,54,125,.04),2px 8px 14px rgba(16,54,125,.1)}
            50% {transform:rotateY(180deg);box-shadow:0 0 0 6px rgba(165,206,0,.2),0 8px 32px rgba(165,206,0,.2)}
            75% {transform:rotateY(270deg);box-shadow:0 0 0 2px rgba(16,54,125,.04),2px 8px 14px rgba(16,54,125,.1)}
            100%{transform:rotateY(360deg);box-shadow:0 0 0 6px rgba(16,54,125,.08),0 8px 32px rgba(16,54,125,.18)}
        }
        .school-name{font-family:'Space Grotesk',sans-serif;font-size:15px;font-weight:700;color:var(--navy);line-height:1.3;text-transform:uppercase;letter-spacing:.04em}
        .school-divider{width:40px;height:3px;background:var(--sky);border-radius:2px;margin:12px auto}
        .school-sub{font-size:11.5px;color:#7a8fad;letter-spacing:.03em}
        .system-tag{display:inline-flex;align-items:center;gap:6px;background:var(--navy);color:white;padding:5px 14px;border-radius:20px;font-size:11px;font-weight:600;letter-spacing:.04em;margin-top:10px}
        .system-tag span{color:var(--sky)}

        /* RIGHT */
        .right{flex:1;background:#1c3f8a;display:flex;align-items:center;justify-content:center;padding:50px 44px;position:relative}
        .form-wrap{width:100%;max-width:320px}
        .form-title{font-family:'Space Grotesk',sans-serif;font-size:32px;font-weight:800;color:#fff;margin-bottom:6px;letter-spacing:-.02em}
        .form-sub{font-size:13.5px;color:rgba(255,255,255,.5);margin-bottom:28px}

        .field-label{display:block;font-size:12.5px;font-weight:600;color:rgba(255,255,255,.8);margin-bottom:7px}
        .field-wrap{position:relative;margin-bottom:16px}
        .field-icon{position:absolute;left:14px;top:50%;transform:translateY(-50%);color:rgba(255,255,255,.35);font-size:14px}
        .field-input{width:100%;background:rgba(255,255,255,.1);border:1.5px solid rgba(255,255,255,.15);border-radius:10px;padding:12px 14px 12px 40px;color:white;font-size:14px;font-family:inherit;transition:border-color .2s;outline:none}
        .field-input::placeholder{color:rgba(255,255,255,.3)}
        .field-input:focus{border-color:var(--sky);background:rgba(255,255,255,.14)}
        .field-input:disabled{opacity:.5;cursor:not-allowed}
        .pw-toggle{position:absolute;right:12px;top:50%;transform:translateY(-50%);background:none;border:none;color:rgba(255,255,255,.35);cursor:pointer;font-size:14px;padding:4px}
        .pw-toggle:hover{color:rgba(255,255,255,.7)}

        .alert-error  {background:rgba(220,38,38,.15);border:1px solid rgba(220,38,38,.35);border-radius:9px;color:#fca5a5;font-size:13px;padding:11px 14px;margin-bottom:16px;display:flex;align-items:flex-start;gap:9px}
        .alert-warning{background:rgba(234,179,8,.15);border:1px solid rgba(234,179,8,.35);border-radius:9px;color:#fde68a;font-size:13px;padding:11px 14px;margin-bottom:16px;display:flex;align-items:flex-start;gap:9px}
        .lockout-timer{font-family:'Space Grotesk',sans-serif;font-size:28px;font-weight:800;color:#fca5a5;text-align:center;margin:4px 0 0}
        .attempt-dots{display:flex;gap:5px;margin-bottom:14px;align-items:center}
        .attempt-dot{width:8px;height:8px;border-radius:50%;background:rgba(255,255,255,.2)}
        .attempt-dot.used{background:#dc2626}

        .btn-login{width:100%;padding:13px;background:var(--sky);color:var(--navy);border:none;border-radius:10px;font-family:'Space Grotesk',sans-serif;font-size:15px;font-weight:700;cursor:pointer;letter-spacing:.02em;transition:all .2s;display:flex;align-items:center;justify-content:center;gap:8px;margin-top:4px}
        .btn-login:hover:not(:disabled){background:var(--skyd);transform:translateY(-1px);box-shadow:0 6px 20px rgba(165,206,0,.35)}
        .btn-login:disabled{opacity:.5;cursor:not-allowed;transform:none}

        .roles-row{display:flex;gap:8px;justify-content:center;margin-top:20px;flex-wrap:wrap}
        .role-chip{padding:4px 12px;border-radius:20px;font-size:11px;font-weight:600;background:rgba(255,255,255,.08);color:rgba(255,255,255,.4);border:1px solid rgba(255,255,255,.1)}
        .sec-notice{display:flex;align-items:center;justify-content:center;gap:6px;font-size:11px;color:rgba(255,255,255,.28);margin-top:16px}
        .dots{position:absolute;bottom:28px;right:28px;display:grid;grid-template-columns:repeat(5,6px);gap:5px}
        .dots span{width:6px;height:6px;border-radius:50%;background:rgba(255,255,255,.12);display:block}
        .grecaptcha-badge{visibility:hidden !important}
        @media(max-width:680px){.left{display:none}.card{max-width:420px}.right{border-radius:28px;padding:40px 28px}}
    </style>
</head>
<body>
<div class="card">
    <!-- LEFT -->
    <div class="left">
        <svg class="blob-bg" viewBox="0 0 440 560" xmlns="http://www.w3.org/2000/svg" preserveAspectRatio="xMidYMid slice">
            <defs><radialGradient id="g1" cx="50%" cy="50%" r="50%"><stop offset="0%" stop-color="#dce9ff"/><stop offset="100%" stop-color="#f0f6ff"/></radialGradient></defs>
            <rect width="440" height="560" fill="#f0f6ff"/>
            <path d="M60,100 C20,60 -10,200 30,300 C70,400 10,480 80,530 C150,580 260,560 340,510 C420,460 470,360 430,250 C390,140 380,40 280,20 C180,0 100,140 60,100 Z" fill="url(#g1)" opacity=".85"/>
            <circle cx="360" cy="460" r="40" fill="#dce9ff" opacity=".5"/>
            <circle cx="40"  cy="420" r="25" fill="#cde0ff" opacity=".4"/>
        </svg>
        <div class="school-info">
            <div class="logo-wrap">
                <img class="logo-img"
                     src="https://tse3.mm.bing.net/th/id/OIP.BgRlMYA97KMSAWN7IvzznQHaHa?pid=Api&P=0&h=180"
                     alt="NLIS Logo"
                     onerror="this.src='https://via.placeholder.com/150?text=NLIS'">
            </div>
            <div class="school-name">New Lambunao<br>Integrated School</div>
            <div class="school-divider"></div>
            <div class="school-sub">Lambunao, Iloilo &bull; Est. 1953</div>
            <div class="system-tag"><i class="fas fa-qrcode"></i> Smart<span>Attend</span>&nbsp;System</div>
        </div>
    </div>

    <!-- RIGHT -->
    <div class="right">
        <div class="form-wrap">
            <div class="form-title">Welcome Back 👋</div>
            <div class="form-sub">Sign in to your account to continue</div>

            <?php if ($timeoutMsg): ?>
                <div class="alert-warning"><i class="fas fa-clock" style="flex-shrink:0;margin-top:2px"></i><span><?= htmlspecialchars($timeoutMsg) ?></span></div>
            <?php endif; ?>

            <?php if ($error): ?>
                <div class="alert-error">
                    <i class="fas fa-<?= $lockoutSecs > 0 ? 'lock' : 'exclamation-circle' ?>" style="flex-shrink:0;margin-top:2px"></i>
                    <div><?= $error ?><?php if ($lockoutSecs > 0): ?><div class="lockout-timer" id="countdownTimer"></div><?php endif; ?></div>
                </div>
            <?php endif; ?>

            <?php if ($failures > 0 && $lockoutSecs === 0): ?>
                <div class="attempt-dots">
                    <?php for ($i = 0; $i < SA_MAX_ATTEMPTS; $i++): ?>
                        <div class="attempt-dot <?= $i < $failures ? 'used' : '' ?>"></div>
                    <?php endfor; ?>
                    <span style="font-size:11px;color:rgba(255,255,255,.4);margin-left:6px"><?= $attemptsLeft ?> left</span>
                </div>
            <?php endif; ?>

            <form method="POST" id="loginForm">
                <?= csrfField() ?>
                <input type="hidden" name="g-recaptcha-response" id="rcToken">

                <label class="field-label">Email Address</label>
                <div class="field-wrap">
                    <i class="fas fa-envelope field-icon"></i>
                    <input type="email" name="email" class="field-input"
                           placeholder="Enter your email"
                           value="<?= htmlspecialchars($_POST['email'] ?? '') ?>"
                           <?= $lockoutSecs > 0 ? 'disabled' : '' ?>
                           required autocomplete="email">
                </div>

                <label class="field-label">Password</label>
                <div class="field-wrap">
                    <i class="fas fa-lock field-icon"></i>
                    <input type="password" name="password" id="pw" class="field-input"
                           placeholder="Enter your password"
                           <?= $lockoutSecs > 0 ? 'disabled' : '' ?>
                           required autocomplete="current-password">
                    <button type="button" class="pw-toggle" onclick="togglePw()" tabindex="-1">
                        <i class="fas fa-eye" id="pwIcon"></i>
                    </button>
                </div>

                <button type="submit" class="btn-login" id="loginBtn" <?= $lockoutSecs > 0 ? 'disabled' : '' ?>>
                    <span id="btnText">Sign In</span>
                    <i class="fas fa-arrow-right" id="btnIcon"></i>
                </button>
            </form>

            <div class="sec-notice"><i class="fas fa-shield-alt"></i> Protected by reCAPTCHA v3 &bull; Brute Force Detection</div>

            <div class="roles-row">
                <span class="role-chip"><i class="fas fa-user-shield"></i> Admin</span>
                <span class="role-chip"><i class="fas fa-chalkboard-teacher"></i> Teacher</span>
                <span class="role-chip"><i class="fas fa-user-graduate"></i> Student</span>
            </div>
        </div>
        <div class="dots"><?php for($i=0;$i<25;$i++) echo '<span></span>'; ?></div>
    </div>
</div>

<script src="https://www.google.com/recaptcha/api.js?render=6LdaUKAsAAAAAPSaXIvrwT1OMuIAisKxqC99aJsP"></script>
<script>
function togglePw() {
    const pw = document.getElementById('pw'), icon = document.getElementById('pwIcon');
    pw.type = pw.type === 'password' ? 'text' : 'password';
    icon.classList.toggle('fa-eye'); icon.classList.toggle('fa-eye-slash');
}

<?php if ($lockoutSecs > 0): ?>
let remaining = <?= (int)$lockoutSecs ?>;
const timerEl = document.getElementById('countdownTimer');
function updateTimer() {
    if (remaining <= 0) {
        timerEl.textContent = '';
        document.getElementById('loginBtn').disabled = false;
        document.querySelectorAll('.field-input').forEach(f => f.disabled = false);
        return;
    }
    const m = String(Math.floor(remaining/60)).padStart(2,'0');
    const s = String(remaining%60).padStart(2,'0');
    timerEl.textContent = m + ':' + s;
    remaining--;
    setTimeout(updateTimer, 1000);
}
updateTimer();
<?php endif; ?>

document.getElementById('loginForm').addEventListener('submit', function(e) {
    e.preventDefault();
    const btn = document.getElementById('loginBtn');
    const txt = document.getElementById('btnText');
    const ico = document.getElementById('btnIcon');
    btn.disabled = true;
    txt.textContent = 'Signing in...';
    ico.className = 'fas fa-spinner fa-spin';

    const isLocalhost = ['localhost', '127.0.0.1'].includes(location.hostname);

    if (isLocalhost || typeof grecaptcha === 'undefined') {
        // Skip reCAPTCHA on localhost - server will bypass anyway
        document.getElementById('rcToken').value = 'localhost-bypass';
        document.getElementById('loginForm').submit();
        return;
    }

    grecaptcha.ready(function() {
        grecaptcha.execute('6LdaUKAsAAAAAPSaXIvrwT1OMuIAisKxqC99aJsP', {action: 'login'})
        .then(function(token) {
            document.getElementById('rcToken').value = token;
            document.getElementById('loginForm').submit();
        })
        .catch(function() {
            document.getElementById('loginForm').submit();
        });
    });
});
</script>
</body>
</html>

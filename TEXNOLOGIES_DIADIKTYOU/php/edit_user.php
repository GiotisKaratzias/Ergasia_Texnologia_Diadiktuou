<?php
declare(strict_types=1);
mb_internal_encoding('UTF-8');

/* helpers */
function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }
function get_pdo(): PDO {
  $dbHost = getenv('DB_HOST') ?: 'localhost';
  $dbName = getenv('DB_NAME') ?: 'demo_site';
  $dbUser = getenv('DB_USER') ?: 'root';
  $dbPass = getenv('DB_PASS') ?: '';
  $dsn = "mysql:host=$dbHost;dbname=$dbName;charset=utf8mb4";
  $opts = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
  ];
  return new PDO($dsn, $dbUser, $dbPass, $opts);
}
function render(string $title, string $body): never {
  header('Content-Type: text/html; charset=UTF-8');
  echo <<<HTML
<!doctype html><html lang="el"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>{$title}</title><link rel="stylesheet" href="styles.css">
</head><body><main class="container">{$body}</main></body></html>
HTML;
  exit;
}

$pdo = get_pdo();

/* handle POST */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $id        = (int)($_POST['id'] ?? 0);
  $firstname = trim((string)($_POST['firstname'] ?? ''));
  $lastname  = trim((string)($_POST['lastname'] ?? ''));
  $username  = trim((string)($_POST['username'] ?? ''));
  $email     = trim((string)($_POST['email'] ?? ''));
  $password  = (string)($_POST['password'] ?? '');

  $errors = [];
  if ($id <= 0) $errors[] = 'Μη έγκυρο id.';
  if ($firstname === '' || mb_strlen($firstname) < 3) $errors[] = "Το όνομα είναι υποχρεωτικό (>= 3 χαρακτήρες).";
  if ($lastname === ''  || mb_strlen($lastname)  < 3) $errors[] = "Το επώνυμο είναι υποχρεωτικό (>= 3 χαρακτήρες).";
  if ($username === ''  || mb_strlen($username)  < 3) $errors[] = "Το username είναι υποχρεωτικό (>= 3 χαρακτήρες).";
  if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = "Το email είναι υποχρεωτικό και πρέπει να είναι έγκυρο.";

  if ($errors) {
    $items = '<ul class="alert">'.implode('', array_map(fn($e)=>'<li>'.h($e).'</li>', $errors)).'</ul>';
    render('Σφάλματα', "<h2>Σφάλματα</h2>{$items}<p><a class='btn' href='edit_user.php?id={$id}'>Επιστροφή</a></p>");
  }

  $pwdHash = $password !== '' ? password_hash($password, PASSWORD_DEFAULT) : null;

  $sql = "UPDATE users
          SET firstname = :firstname,
              lastname  = :lastname,
              username  = :username,
              email     = :email,
              password_hash = IFNULL(:password_hash, password_hash)
          WHERE id = :id";
  try {
    $stmt = $pdo->prepare($sql);
    $stmt->execute([
      ':firstname' => $firstname,
      ':lastname'  => $lastname,
      ':username'  => $username,
      ':email'     => $email,
      ':password_hash' => $pwdHash,
      ':id'        => $id,
    ]);
  } catch (PDOException $e) {
    if ($e->getCode() === '23000') {
      render('Αποτυχία ενημέρωσης', "
        <h2>Αποτυχία ενημέρωσης</h2>
        <p class='alert'>Το <strong>username</strong> ή το <strong>email</strong> χρησιμοποιείται ήδη.</p>
        <p><a class='btn' href='edit_user.php?id={$id}'>Επιστροφή</a></p>
      ");
    }
    render('Σφάλμα', "<h2>Σφάλμα</h2><p class='alert'>".h($e->getMessage())."</p><p><a class='btn' href='edit_user.php?id={$id}'>Επιστροφή</a></p>");
  }

  render('Επιτυχία', "
    <h2>Η ενημέρωση ολοκληρώθηκε</h2>
    <p><a class='btn' href='view_user.php?id={$id}'>Πίσω στο προφίλ</a></p>
  ");
}

/* GET: load user & show form */
$id = null;
if (isset($_GET['id']) && ctype_digit($_GET['id'])) {
  $id = (int)$_GET['id'];
} elseif (isset($_GET['username'])) {
  $stmt = $pdo->prepare("SELECT id FROM users WHERE username = ?");
  $stmt->execute([trim((string)$_GET['username'])]);
  if ($row = $stmt->fetch()) $id = (int)$row['id'];
}
if (!$id) render('Δεν βρέθηκε', '<h2>Δεν βρέθηκε χρήστης</h2><p><a class="btn" href="html1.html">Αρχική</a></p>');

$stmt = $pdo->prepare("SELECT id, firstname, lastname, username, email FROM users WHERE id = ?");
$stmt->execute([$id]);
$user = $stmt->fetch();
if (!$user) render('Δεν βρέθηκε', '<h2>Δεν βρέθηκε χρήστης</h2><p><a class="btn" href="html1.html">Αρχική</a></p>');

render('Επεξεργασία χρήστη', '
  <h1>Επεξεργασία προφίλ</h1>
  <form method="POST" action="edit_user.php">
    <input type="hidden" name="id" value="'.h((string)$user['id']).'">

    <label>Όνομα
      <input type="text" name="firstname" required minlength="3" maxlength="50" value="'.h($user['firstname']).'">
    </label>

    <label>Επώνυμο
      <input type="text" name="lastname" required minlength="3" maxlength="50" value="'.h($user['lastname']).'">
    </label>

    <label>Username
      <input type="text" name="username" required minlength="3" maxlength="50" value="'.h($user['username']).'">
    </label>

    <label>Email
      <input type="email" name="email" required maxlength="120" value="'.h($user['email']).'">
    </label>

    <label>Νέος κωδικός (προαιρετικό)
      <input type="password" name="password" minlength="8" maxlength="64" placeholder="Αφήστε κενό για να μην αλλάξει">
    </label>

    <div class="actions" style="margin-top:1rem">
      <button type="submit" class="btn">Αποθήκευση</button>
      <a class="btn btn-secondary" href="view_user.php?id='.$user['id'].'">Άκυρο</a>
    </div>
  </form>
');

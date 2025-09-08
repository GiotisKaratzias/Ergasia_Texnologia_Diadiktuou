<?php
// senddata.php
declare(strict_types=1);
mb_internal_encoding('UTF-8');

// ΡΥΘΜΙΣΕΙΣ ΒΑΣΗΣ 
$dbHost = getenv('DB_HOST') ?: 'localhost';
$dbName = getenv('DB_NAME') ?: 'demo_site';
$dbUser = getenv('DB_USER') ?: 'root';
$dbPass = getenv('DB_PASS') ?: ''; 

//  ΣΥΝΔΕΣΗ PDO 
$dsn = "mysql:host=$dbHost;dbname=$dbName;charset=utf8mb4";
$options = [
  PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
  PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
  PDO::ATTR_EMULATE_PREPARES => false,
];

try {
  $pdo = new PDO($dsn, $dbUser, $dbPass, $options);
} catch (Throwable $e) {
  render('Σφάλμα', "
    <h2>Σφάλμα σύνδεσης στη βάση</h2>
    <p>" . h($e->getMessage()) . "</p>
    <p><a class='btn' href='eggrafh.html'>Επιστροφή</a></p>
  ");
}

//  ΛΗΨΗ ΔΕΔΟΜΕΝΩΝ  
$src = $_SERVER['REQUEST_METHOD'] === 'POST' ? $_POST : $_GET;
$firstname = trim((string)($src['firstname'] ?? ''));
$lastname  = trim((string)($src['lastname']  ?? ''));
$username  = trim((string)($src['username']  ?? ''));
$email     = trim((string)($src['email']     ?? ($src['eimail'] ?? ''))); // υποστήριξη και για 'eimail'
$password  = (string)($src['password'] ?? '');

//  ΕΛΕΓΧΟΙ 
$errors = [];
if ($firstname === '' || mb_strlen($firstname) < 3) $errors[] = "Το όνομα είναι υποχρεωτικό (>= 3 χαρακτήρες).";
if ($lastname === ''  || mb_strlen($lastname)  < 3) $errors[] = "Το επώνυμο είναι υποχρεωτικό (>= 3 χαρακτήρες).";
if ($username === ''  || mb_strlen($username)  < 3) $errors[] = "Το username είναι υποχρεωτικό (>= 3 χαρακτήρες).";
if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = "Το email είναι υποχρεωτικό και πρέπει να είναι έγκυρο.";
if ($password === '' || mb_strlen($password) < 8) $errors[] = "Το password είναι υποχρεωτικό (>= 8 χαρακτήρες).";

if ($errors) {
  $items = '<ul class="alert">' . implode('', array_map(fn($e) => '<li>'.h($e).'</li>', $errors)) . '</ul>';
  render('Σφάλματα φόρμας', "
    <h2>Σφάλματα φόρμας</h2>
    {$items}
    <p><a class='btn' href='eggrafh.html'>Επιστροφή στη φόρμα</a></p>
  ");
}

// HASH ΚΩΔΙΚΟΥ
$pwdHash = password_hash($password, PASSWORD_DEFAULT);

// ΕΙΣΑΓΩΓΗ 
$sql = "INSERT INTO users (firstname, lastname, username, email, password_hash)
        VALUES (:firstname, :lastname, :username, :email, :password_hash)";
try {
  $stmt = $pdo->prepare($sql);
  $stmt->execute([
    ':firstname' => $firstname,
    ':lastname'  => $lastname,
    ':username'  => $username,
    ':email'     => $email,
    ':password_hash' => $pwdHash,
  ]);
} catch (PDOException $e) {
  if ($e->getCode() === '23000') {
    render('Αποτυχία εγγραφής', "
      <h2>Αποτυχία εγγραφής</h2>
      <p class='alert'>Το <strong>username</strong> ή το <strong>email</strong> χρησιμοποιείται ήδη.</p>
      <p><a class='btn' href='eggrafh.html'>Επιστροφή στη φόρμα</a></p>
    ");
  }
  render('Σφάλμα', "
    <h2>Σφάλμα κατά την εισαγωγή</h2>
    <p class='alert'>" . h($e->getMessage()) . "</p>
    <p><a class='btn' href='eggrafh.html'>Επιστροφή</a></p>
  ");
}

// ΕΠΙΤΥΧΙΑ 
render('Επιτυχής εγγραφή', "
  <h2>Η εγγραφή ολοκληρώθηκε!</h2>
  <p>Καλώς ήρθες, <strong>" . h($firstname) . " " . h($lastname) . "</strong>.</p>
  <p><a class='btn' href='html1.html'>Πίσω στην αρχική</a></p>
");

//  ΒΟΗΘΗΤΙΚΑ 
function h(string $s): string {
  return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}

function render(string $title, string $bodyHtml): never {
  header('Content-Type: text/html; charset=UTF-8');
  echo <<<HTML
<!doctype html>
<html lang="el">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>{$title}</title>
  <link rel="stylesheet" href="styles.css">
</head>
<body>
  <main class="container">
    {$bodyHtml}
  </main>
</body>
</html>
HTML;
  exit;
}

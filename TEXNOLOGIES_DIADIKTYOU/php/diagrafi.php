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

/* POST: εκτέλεση διαγραφής */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $id = (int)($_POST['id'] ?? 0);
  if ($id <= 0) {
    render('Σφάλμα', '<h2>Μη έγκυρο αίτημα</h2><p><a class="btn" href="html1.html">Αρχική</a></p>');
  }

  try {
    $pdo->beginTransaction();
    // Διαγραφή λιστών (αν έχεις ON DELETE CASCADE, αυτό απλά δεν θα βρει τίποτα — δεν πειράζει)
    $stmt = $pdo->prepare("DELETE FROM lists WHERE user_id = ?");
    $stmt->execute([$id]);
    // Διαγραφή χρήστη
    $stmt = $pdo->prepare("DELETE FROM users WHERE id = ?");
    $stmt->execute([$id]);
    $pdo->commit();
  } catch (Throwable $e) {
    $pdo->rollBack();
    render('Σφάλμα', "<h2>Αποτυχία διαγραφής</h2><p class='alert'>".h($e->getMessage())."</p><p><a class='btn' href='view_user.php?id={$id}'>Επιστροφή</a></p>");
  }

  render('Ολοκληρώθηκε', "
    <h2>Το προφίλ διαγράφηκε</h2>
    <p>Διαγράφηκαν και όλες οι λίστες του χρήστη.</p>
    <p><a class='btn' href='html1.html'>Αρχική</a></p>
  ");
}

/* GET: σελίδα επιβεβαίωσης */
$id = null;
if (isset($_GET['id']) && ctype_digit($_GET['id'])) {
  $id = (int)$_GET['id'];
} elseif (isset($_GET['username'])) {
  $stmt = $pdo->prepare("SELECT id FROM users WHERE username = ?");
  $stmt->execute([trim((string)$_GET['username'])]);
  if ($row = $stmt->fetch()) $id = (int)$row['id'];
}
if (!$id) render('Δεν βρέθηκε', '<h2>Δεν βρέθηκε χρήστης</h2><p><a class="btn" href="html1.html">Αρχική</a></p>');

$stmt = $pdo->prepare("SELECT id, username FROM users WHERE id = ?");
$stmt->execute([$id]);
$user = $stmt->fetch();
if (!$user) render('Δεν βρέθηκε', '<h2>Δεν βρέθηκε χρήστης</h2><p><a class="btn" href="html1.html">Αρχική</a></p>');

$stmt = $pdo->prepare("SELECT COUNT(*) AS c FROM lists WHERE user_id = ?");
$stmt->execute([$id]);
$countLists = (int)($stmt->fetch()['c'] ?? 0);

render('Διαγραφή χρήστη', '
  <h1>Διαγραφή προφίλ</h1>
  <p>Θέλεις σίγουρα να διαγράψεις το προφίλ του χρήστη <strong>'.h($user['username']).'</strong>;</p>
  <p class="alert">Η ενέργεια είναι μη αναστρέψιμη. Θα διαγραφούν και όλες οι λίστες του (σύνολο: '.h((string)$countLists).').</p>
  <form method="POST" action="delete_user.php">
    <input type="hidden" name="id" value="'.h((string)$user['id']).'">
    <button type="submit" class="btn">Ναι, διαγραφή</button>
    <a class="btn btn-secondary" href="view_user.php?id='.$user['id'].'">Άκυρο</a>
  </form>
');

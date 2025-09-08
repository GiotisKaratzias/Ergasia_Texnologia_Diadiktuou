<?php
// php/profil.php
@include_once __DIR__ . '/db_connect.php';

if (!isset($pdo) || !($pdo instanceof PDO)) {
  http_response_code(500); echo "DB connection error"; exit;
}

// προσωρινά ο "συνδεδεμένος" χρήστης
$currentUserId = 1;

function getUserByUsername(PDO $pdo, string $username): ?array {
  $st = $pdo->prepare('SELECT id, firstname, lastname, username, email, created_at FROM users WHERE username = ?');
  $st->execute([$username]);
  $row = $st->fetch();
  return $row ?: null;
}
function getUserIdByUsername(PDO $pdo, string $username): ?int {
  $st = $pdo->prepare('SELECT id FROM users WHERE username = ?');
  $st->execute([$username]);
  $id = $st->fetchColumn();
  return $id ? (int)$id : null;
}
function isFollowing(PDO $pdo, int $followerId, int $followedId): bool {
  $st = $pdo->prepare('SELECT 1 FROM follows WHERE follower_id = ? AND followed_id = ? LIMIT 1');
  $st->execute([$followerId, $followedId]);
  return (bool)$st->fetchColumn();
}

// Follow/Unfollow
$msg = '';
if (isset($_GET['action']) && isset($_POST['target_username'])) {
  $action = $_GET['action'];
  $targetUsername = trim((string)$_POST['target_username']);
  if ($targetUsername !== '') {
    $targetId = getUserIdByUsername($pdo, $targetUsername);
    if ($targetId && $targetId !== $currentUserId) {
      if ($action === 'follow') {
        $st = $pdo->prepare('INSERT IGNORE INTO follows (follower_id, followed_id) VALUES (?, ?)');
        $st->execute([$currentUserId, $targetId]);
        $msg = "Ακολούθησες τον/την " . htmlspecialchars($targetUsername) . ".";
      } elseif ($action === 'unfollow') {
        $st = $pdo->prepare('DELETE FROM follows WHERE follower_id = ? AND followed_id = ?');
        $st->execute([$currentUserId, $targetId]);
        $msg = "Έπαψες να ακολουθείς τον/την " . htmlspecialchars($targetUsername) . ".";
      }
    } else {
      $msg = "Δεν βρέθηκε χρήστης ή είναι ο ίδιος με εσένα.";
    }
  }
}

$viewUsername = isset($_GET['username']) ? trim((string)$_GET['username']) : '';
$viewUser = $viewUsername !== '' ? getUserByUsername($pdo, $viewUsername) : null;
$viewUserId = $viewUser['id'] ?? null;

function fetchUserLists(PDO $pdo, int $ownerId, bool $includePrivate): array {
  if ($includePrivate) {
    $st = $pdo->prepare('SELECT id, title, description, is_public, created_at FROM lists WHERE user_id = ? ORDER BY created_at DESC');
    $st->execute([$ownerId]);
  } else {
    $st = $pdo->prepare('SELECT id, title, description, is_public, created_at FROM lists WHERE user_id = ? AND is_public = 1 ORDER BY created_at DESC');
    $st->execute([$ownerId]);
  }
  return $st->fetchAll();
}
function fetchFollowedPublicLists(PDO $pdo, int $followerId): array {
  $sql = "
    SELECT l.id, l.title, l.description, l.is_public, l.created_at, u.username
    FROM lists l
    JOIN follows f ON f.followed_id = l.user_id
    JOIN users u   ON u.id = l.user_id
    WHERE f.follower_id = :me
      AND l.is_public = 1
    ORDER BY l.created_at DESC
  ";
  $st = $pdo->prepare($sql);
  $st->execute([':me' => $followerId]);
  return $st->fetchAll();
}
?>
<!doctype html>
<html lang="el" data-theme="light">
<head>
  <meta charset="utf-8">
  <title>Προβολή Προφίλ</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link rel="stylesheet" href="styles.css">
</head>
<body>
<header class="site-header">
  <a href="html1.html" class="logo">Σελίδα Αναπαραγωγής Περιεχομένου Ροής</a>
  <nav class="nav">
    <a href="html1.html">Σκοπός &amp; Εγγραφή</a>
    <a href="help.html">Βοήθεια</a>
    <a href="profile.html" aria-current="page">Προφίλ</a>
  </nav>
  <button id="theme-toggle" class="theme-toggle" aria-pressed="false" title="Εναλλαγή θέματος"><span class="icon"></span><span class="label">Theme</span></button>
</header>

<main class="container">
  <h1>Προβολή Προφίλ</h1>

  <?php if (!empty($msg)): ?>
    <div class="card" style="padding:10px;margin-bottom:1rem;background:var(--surface);border:1px solid var(--border);">
      <?= $msg ?>
    </div>
  <?php endif; ?>

  <form action="profil.php" method="GET" class="card" style="margin-bottom:0.75rem">
    <label>Username
      <input type="text" name="username" required minlength="3" maxlength="50" placeholder="π.χ. giotis" value="<?= htmlspecialchars($viewUsername) ?>">
    </label>
    <div class="actions" style="margin-top:0.5rem">
      <button type="submit" class="btn">Προβολή προφίλ</button>
    </div>
  </form>

  <?php if ($viewUser): ?>
    <section class="card" style="padding:1rem;margin-bottom:1rem">
      <h2>Στοιχεία χρήστη</h2>
      <p><strong>Όνομα:</strong> <?= htmlspecialchars($viewUser['firstname']) ?></p>
      <p><strong>Επώνυμο:</strong> <?= htmlspecialchars($viewUser['lastname']) ?></p>
      <p><strong>Username:</strong> <?= htmlspecialchars($viewUser['username']) ?></p>
      <p><strong>Email:</strong> <?= htmlspecialchars($viewUser['email']) ?></p>
      <p class="hint">Εγγραφή: <?= htmlspecialchars($viewUser['created_at']) ?></p>

      <?php if ((int)$viewUserId !== (int)$currentUserId): ?>
        <?php $alreadyFollowing = isFollowing($pdo, $currentUserId, (int)$viewUserId); ?>
        <?php if ($alreadyFollowing): ?>
          <form method="POST" action="profil.php?action=unfollow&amp;username=<?= urlencode($viewUsername) ?>" style="margin-top:0.5rem">
            <input type="hidden" name="target_username" value="<?= htmlspecialchars($viewUsername) ?>">
            <button type="submit" class="btn">Σταμάτα να ακολουθείς</button>
          </form>
        <?php else: ?>
          <form method="POST" action="profil.php?action=follow&amp;username=<?= urlencode($viewUsername) ?>" style="margin-top:0.5rem">
            <input type="hidden" name="target_username" value="<?= htmlspecialchars($viewUsername) ?>">
            <button type="submit" class="btn">Ακολούθησε</button>
          </form>
        <?php endif; ?>
      <?php endif; ?>
    </section>

    <section class="card" style="padding:1rem;margin-bottom:1rem">
      <h2>Λίστες του χρήστη <?= htmlspecialchars($viewUser['username']) ?></h2>
      <?php
        $includePrivate = ((int)$currentUserId === (int)$viewUserId);
        $lists = fetchUserLists($pdo, (int)$viewUserId, $includePrivate);
        if ($lists):
      ?>
        <ul>
          <?php foreach ($lists as $ls): ?>
            <?php
              $listId = (int)$ls['id'];
              $title  = htmlspecialchars($ls['title']);
              $desc   = htmlspecialchars((string)$ls['description']);
              $vis    = $ls['is_public'] ? "Δημόσια" : "Ιδιωτική";
            ?>
            <li style="margin-bottom:0.5rem">
              <strong><?= $title ?></strong> (<?= $vis ?>)<br>
              <?php if ($desc): ?><em><?= $desc ?></em><br><?php endif; ?>
              <a class="btn" href="lists.php?action=view&amp;id=<?= $listId ?>">📂 Προβολή</a>
              <?php if ((int)$currentUserId === (int)$viewUserId): ?>
                | <a class="btn" href="lists.php?action=add_item&amp;id=<?= $listId ?>">➕ Προσθήκη video</a>
                | <a class="btn" href="lists.php?action=search&amp;id=<?= $listId ?>">🔍 Αναζήτηση YouTube</a>
              <?php endif; ?>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php else: ?>
        <p>Δεν υπάρχουν λίστες.</p>
      <?php endif; ?>

      <?php if ((int)$currentUserId === (int)$viewUserId): ?>
        <p style="margin-top:0.5rem"><a class="btn" href="lists.php?action=create">➕ Δημιουργία νέας λίστας</a></p>
      <?php endif; ?>
    </section>
  <?php endif; ?>

  <section class="card" style="padding:1rem;margin-bottom:1rem">
    <h2>Λίστες που ακολουθώ (δημόσιες)</h2>
    <?php
      $followed = fetchFollowedPublicLists($pdo, (int)$currentUserId);
      if ($followed):
    ?>
      <ul>
        <?php foreach ($followed as $r): ?>
          <?php
            $listId = (int)$r['id'];
            $owner  = htmlspecialchars($r['username']);
            $title  = htmlspecialchars($r['title']);
            $desc   = htmlspecialchars((string)$r['description']);
          ?>
          <li style="margin-bottom:0.5rem">
            <strong><?= $title ?></strong> — του/της <?= $owner ?><br>
            <?php if ($desc): ?><em><?= $desc ?></em><br><?php endif; ?>
            <a class="btn" href="lists.php?action=view&amp;id=<?= $listId ?>">📂 Προβολή λίστας</a>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php else: ?>
      <p>Δεν εμφανίζονται δημόσιες λίστες από χρήστες που ακολουθείς.</p>
    <?php endif; ?>

    <div style="margin-top:0.75rem">
      <h3>Ακολούθησε χρήστη</h3>
      <form method="POST" action="profil.php?action=follow">
        <input type="text" name="target_username" required placeholder="username">
        <button type="submit" class="btn">Ακολούθησε</button>
      </form>
    </div>
  </section>

  <p><a href="profile.html" class="btn btn-secondary">🔙 Πίσω</a></p>
</main>

<script>
const btn=document.querySelector('#theme-toggle');
if(btn){const root=document.documentElement;
function setTheme(t){root.setAttribute('data-theme',t);document.cookie="theme="+t+";path=/;max-age=31536000";btn.setAttribute('aria-pressed',t==='dark');}
const m=document.cookie.match(/(?:^|;\\s*)theme=(dark|light)/);if(m)setTheme(m[1]);
btn.addEventListener('click',()=>{const cur=root.getAttribute('data-theme')||'light';setTheme(cur==='light'?'dark':'light');});}
</script>
</body>
</html>

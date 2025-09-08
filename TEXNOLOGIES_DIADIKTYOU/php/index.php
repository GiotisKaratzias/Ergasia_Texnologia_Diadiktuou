<?php
// index.php — όλα σε ένα: κοινό header/menu + απλός router (?page=...)
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/db_connect.php'; // προαιρετικά: για σελίδες που χρειάζονται DB

// ---- απλό "auth" για την άσκηση ----
function isAuthenticated(): bool { return !empty($_SESSION['user_id']); }
function currentUserId(): ?int { return isAuthenticated() ? (int)$_SESSION['user_id'] : null; }
function currentUsername(): ?string { return isAuthenticated() ? ($_SESSION['username'] ?? 'demo') : null; }

// demo login/logout routes
if (($_GET['page'] ?? '') === 'login') {
  $_SESSION['user_id'] = 1; $_SESSION['username'] = 'demo';
  header('Location: index.php'); exit;
}
if (($_GET['page'] ?? '') === 'logout') {
  session_destroy(); header('Location: index.php'); exit;
}

// μικρό helper για breadcrumbs
function breadcrumb(array $items): string {
  $parts = [];
  foreach ($items as $label => $href) {
    if ($href) $parts[] = '<a href="'.htmlspecialchars($href).'">'.htmlspecialchars($label).'</a>';
    else $parts[] = '<span>'.htmlspecialchars($label).'</span>';
  }
  return '<nav class="breadcrumbs">'.implode(' › ', $parts).'</nav>';
}

// ---- κοινό HEADER (conditional menu) ----
function render_header(): void { ?>
  <header class="site-header">
    <a href="index.php" class="logo">Σελίδα Αναπαραγωγής Περιεχομένου Ροής</a>
    <nav class="nav">
      <a href="index.php">Αρχική</a>
      <a href="index.php?page=help">Βοήθεια</a>
      <a href="html1.html" >Σκοπός &amp; Εγγραφή</a>

      <?php if (isAuthenticated()): ?>
        <a href="index.php?page=profile&username=<?= urlencode(currentUsername() ?? 'demo') ?>">Προφίλ</a>
        <a href="lists.php">Λίστες</a>
        <a href="export_yaml.php" target="_blank">Open Data (YAML)</a>
        <a href="index.php?page=logout" class="danger">Αποσύνδεση</a>
      <?php else: ?>
        <a href="index.php?page=profile">Προβολή Προφίλ</a>
        <a href="index.php?page=login" class="primary">Σύνδεση</a>
      <?php endif; ?>
    </nav>
    <button id="theme-toggle" class="theme-toggle" aria-pressed="false" title="Εναλλαγή θέματος">
      <span class="icon"></span><span class="label">Theme</span>
    </button>
  </header>
<?php } ?>

<!doctype html>
<html lang="el" data-theme="light">
<head>
  <meta charset="utf-8">
  <title>Ροές Περιεχομένου</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link rel="stylesheet" href="styles.css">
  <style>
    .container{max-width:960px;margin:0 auto;padding:16px}
    .breadcrumbs{font-size:.9rem;margin:.5rem 0 1rem;opacity:.8}
    .card{border:1px solid var(--border);border-radius:12px;padding:12px;background:var(--surface)}
    .btn{display:inline-block;padding:6px 10px;border:1px solid var(--border);border-radius:8px;text-decoration:none}
    .site-header{display:flex;align-items:center;justify-content:space-between;padding:.6rem 1rem;border-bottom:1px solid var(--border);background:var(--surface)}
    .nav a{margin-right:.75rem}
    .nav a.danger{color:#b00}
  </style>
</head>

<script>
(function () {
  const html = document.documentElement;
  const btn  = document.getElementById('theme-toggle');

  // αρχικό theme από localStorage ή από OS (μόνο την 1η φορά)
  let saved = localStorage.getItem('theme');
  if (!saved) {
    saved = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
  }
  html.setAttribute('data-theme', saved);
  if (btn) btn.setAttribute('aria-pressed', String(saved === 'dark'));

  // toggle
  if (btn) {
    btn.addEventListener('click', () => {
      const now = html.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
      html.setAttribute('data-theme', now);
      btn.setAttribute('aria-pressed', String(now === 'dark'));
      localStorage.setItem('theme', now);
    });
  }
})();
</script>


<body>
<?php render_header(); ?>
<main class="container">
<?php
$page = $_GET['page'] ?? 'home';

switch ($page) {
  case 'home':
    echo breadcrumb(['Αρχική' => null]);
    ?>
    <h1>Καλώς ήρθες</h1>
    <p>Απλό demo front controller. Διάλεξε από το μενού επάνω.</p>
    <ul>
        <li><a class="btn" href="index.php?page=help">Βοήθεια</a></li>
        <li><a class="btn" href="index.php?page=profile">Προβολή Προφίλ</a></li>
        <li><a class="btn" href="lists.php?action=create">➕ Δημιουργία λίστας</a></li>
        <li><a class="btn" href="lists.php?action=view&id=1">📂 Προβολή λίστας #1</a></li>
        <li><a class="btn" href="lists.php?action=search&id=1">🔍 Αναζήτηση YouTube</a></li>
        <li><a class="btn" href="export_yaml.php" target="_blank">📤 Open Data (YAML)</a></li>
    </ul>
    <?php
    break;

  case 'help':
    echo breadcrumb(['Αρχική' => 'index.php', 'Βοήθεια' => null]);
    ?>
    <h1>Βοήθεια</h1>
    <div class="card">
      <p>Οδηγίες χρήσης</p>
      <main class="container">
    <h1>Βασική Βοήθεια</h1>
    <p class="lede">Σύντομες οδηγίες για τα βασικά βήματα χρήσης της σελίδας.</p>
    
    <section class="accordion" id="help-accordion">
      <div class="item">
        <h2 class="item-title">
          <button class="accordion-trigger" id="h-1" aria-controls="hp-1" aria-expanded="true">
            1) Δημιουργία προφίλ
          </button>
          </h2>
        <div id="hp-1" class="accordion-panel" role="region" aria-labelledby="h-1">
          <p>Μετά την εγγραφή σας, μεταβείτε στο <strong>Προφίλ</strong>. Εκεί μπορείτε να ανεβάσετε εικόνα, να ορίσετε περιγραφή και να διαχειριστείτε τις ρυθμίσεις απορρήτου.</p>
        </div>
      </div>

      <div class="item">
        <h2 class="item-title">
          <button class="accordion-trigger" id="h-2" aria-controls="hp-2" aria-expanded="false">
            2) Δημιουργία λίστας ροής
          </button>
        </h2>
        <div id="hp-2" class="accordion-panel" role="region" aria-labelledby="h-2" hidden>
          <ol>
            <li>Στο προφίλ σας, πατήστε <strong>Νέα Λίστα</strong>.</li>
            <li>Δώστε τίτλο, προαιρετική περιγραφή και προσθέστε στοιχεία ροής (π.χ. URL, τίτλο).</li>
            <li>Επιλέξτε αν η λίστα είναι <em>Δημόσια</em> ή <em>Ιδιωτική</em>.</li>
            <li>Αποθήκευση. Η λίστα θα εμφανιστεί στη σελίδα προφίλ σας με κουμπί αναπαραγωγής.</li>
          </ol>
        </div>
      </div>

      <div class="item">
        <h2 class="item-title">
          <button class="accordion-trigger" id="h-3" aria-controls="hp-3" aria-expanded="false">
            3) Ιδιωτικότητα λιστών
          </button>
        </h2>
        <div id="hp-3" class="accordion-panel" role="region" aria-labelledby="h-3" hidden>
          <p>Μπορείτε ανά πάσα στιγμή να αλλάξετε την ορατότητα μιας λίστας από <strong>Ιδιωτική</strong> σε <strong>Δημόσια</strong> και το αντίστροφο, μέσα από τη σελίδα επεξεργασίας της λίστας.</p>
        </div>
      </div>

      <div class="item">
        <h2 class="item-title">
          <button class="accordion-trigger" id="h-4" aria-controls="hp-4" aria-expanded="false">
            4) Ακολούθηση χρηστών
          </button>
        </h2>
        <div id="hp-4" class="accordion-panel" role="region" aria-labelledby="h-4" hidden>
          <p>Βρείτε ένα προφίλ και πατήστε <strong>Ακολούθησε</strong>. Οι δημόσιες λίστες του χρήστη θα εμφανίζονται στο δικό σας προφίλ, σε ενότητα «Λίστες που ακολουθώ».</p>
        </div>
      </div>

      <div class="item">
        <h2 class="item-title">
          <button class="accordion-trigger" id="h-5" aria-controls="hp-5" aria-expanded="false">
            5) Αναπαραγωγή λιστών
          </button>
        </h2>
        <div id="hp-5" class="accordion-panel" role="region" aria-labelledby="h-5" hidden>
          <p>Πατήστε το κουμπί <strong>Αναπαραγωγή</strong> δίπλα στη λίστα (στο προφίλ σας ή στο προφίλ χρήστη που ακολουθείτε) για να ξεκινήσει άμεσα η ροή μέσα στη σελίδα.</p>
        </div>
      </div>
    </div>
    <?php
    break;

  case 'profile':
    echo breadcrumb(['Αρχική' => 'index.php', 'Προφίλ' => null]);

    // απλή φόρμα αναζήτησης προφίλ
    $username = trim((string)($_GET['username'] ?? ''));
    ?>
    <h1>Προβολή Προφίλ</h1>
    <form method="get" class="card" style="margin-bottom:.75rem">
      <input type="hidden" name="page" value="profile">
      <label>Username
        <input type="text" name="username" required minlength="3" maxlength="50" value="<?= htmlspecialchars($username) ?>" placeholder="π.χ. demo">
      </label>
      <button type="submit" class="btn">Προβολή</button>
    </form>
    <?php
    if ($username !== '' && isset($pdo) && $pdo instanceof PDO) {
      $st = $pdo->prepare('SELECT id, firstname, lastname, username, email, created_at FROM users WHERE username = ?');
      $st->execute([$username]);
      if ($u = $st->fetch()) {
        ?>
        <section class="card" style="margin-bottom:1rem">
          <h2>Στοιχεία</h2>
          <p><strong>Όνομα:</strong> <?= htmlspecialchars($u['firstname']) ?></p>
          <p><strong>Επώνυμο:</strong> <?= htmlspecialchars($u['lastname']) ?></p>
          <p><strong>Username:</strong> <?= htmlspecialchars($u['username']) ?></p>
          <p><strong>Email:</strong> <?= htmlspecialchars($u['email']) ?></p>
          <p class="hint">Εγγραφή: <?= htmlspecialchars($u['created_at']) ?></p>
          <?php if (isAuthenticated() && (int)$u['id'] === currentUserId()): ?>
            <p>
              <a class="btn" href="lists.php?action=create">➕ Νέα λίστα</a>
              <a class="btn" href="lists.php?action=search">🔍 YouTube</a>
            </p>
          <?php endif; ?>
        </section>
        <?php
        // λίστες (δημόσιες αν άλλος χρήστης, όλες αν ο ίδιος)
        $includePrivate = isAuthenticated() && (int)$u['id'] === currentUserId();
        if ($includePrivate) {
          $st2 = $pdo->prepare('SELECT id, title, description, is_public, created_at FROM lists WHERE user_id = ? ORDER BY created_at DESC');
          $st2->execute([(int)$u['id']]);
        } else {
          $st2 = $pdo->prepare('SELECT id, title, description, is_public, created_at FROM lists WHERE user_id = ? AND is_public = 1 ORDER BY created_at DESC');
          $st2->execute([(int)$u['id']]);
        }
        $lists = $st2->fetchAll();
        ?>
        <section class="card">
          <h2>Λίστες</h2>
          <?php if ($lists): ?>
            <ul>
              <?php foreach ($lists as $ls): ?>
                <li style="margin-bottom:.5rem">
                  <strong><?= htmlspecialchars($ls['title']) ?></strong>
                  <?= $ls['is_public'] ? '(Δημόσια)' : '(Ιδιωτική)' ?><br>
                  <?php if (!empty($ls['description'])): ?><em><?= htmlspecialchars($ls['description']) ?></em><br><?php endif; ?>
                  <a class="btn" href="lists.php?action=view&id=<?= (int)$ls['id'] ?>">📂 Προβολή</a>
                  <?php if ($includePrivate): ?>
                    | <a class="btn" href="lists.php?action=add_item&id=<?= (int)$ls['id'] ?>">➕ Προσθήκη video</a>
                    | <a class="btn" href="lists.php?action=search&id=<?= (int)$ls['id'] ?>">🔍 YouTube</a>
                  <?php endif; ?>
                </li>
              <?php endforeach; ?>
            </ul>
          <?php else: ?>
            <p>Δεν υπάρχουν λίστες.</p>
          <?php endif; ?>
        </section>
        <?php
      } else {
        echo '<p class="card">Δεν βρέθηκε χρήστης.</p>';
      }
    }
    break;

  default:
    http_response_code(404);
    echo breadcrumb(['Αρχική' => 'index.php', '404' => null]);
    echo '<h1>404</h1><p>Η σελίδα δεν βρέθηκε.</p>';
    break;
}
?>
</main>

<script>
// theme toggle (ίδιο με πριν)
const btn=document.querySelector('#theme-toggle');
if(btn){
  const root=document.documentElement;
  function setTheme(t){root.setAttribute('data-theme',t);document.cookie="theme="+t+";path=/;max-age=31536000";btn.setAttribute('aria-pressed',t==='dark');}
  const m=document.cookie.match(/(?:^|;\\s*)theme=(dark|light)/); if(m) setTheme(m[1]);
  btn.addEventListener('click',()=>{const cur=root.getAttribute('data-theme')||'light'; setTheme(cur==='light'?'dark':'light');});
}
</script>
</body>
</html>

<?php
/**
 * lists.php — Ενιαία σελίδα: δημιουργία λίστας, προσθήκη video, προβολή λίστας,
 *             YouTube OAuth + Search (χωρίς Composer, με cURL). */

session_start();
ob_start(); // κρατάει οποιοδήποτε output μέχρι να τελειώσουν τα header()

include __DIR__ . "/db_connect.php"; // $conn (mysqli) & $pdo (PDO αν χρειαστεί)
if (!$conn) { die("DB connection failed"); }

// "Συνδεδεμένος" χρήστης
$current_user_id = 1;

/* OAUTH / YOUTUBE HELPERS */
function load_credentials(): array {
  $path = __DIR__ . '/credentials.json';
  if (!file_exists($path)) { die("Λείπει το php/credentials.json"); }
  $json = json_decode(file_get_contents($path), true);
  if (!isset($json['web']['client_id'], $json['web']['client_secret'])) {
    die("Λάθος δομή credentials.json");
  }
  // Υπολόγισε το redirect URL
  $redirectUri = (isset($_SERVER['HTTPS']) ? 'https://' : 'http://')
               . $_SERVER['HTTP_HOST']
               . rtrim(dirname($_SERVER['PHP_SELF']), '/\\')
               . '/lists.php?action=oauth2callback';
  return [
    'client_id'     => $json['web']['client_id'],
    'client_secret' => $json['web']['client_secret'],
    'redirect_uri'  => $redirectUri,
    'auth_uri'      => 'https://accounts.google.com/o/oauth2/v2/auth',
    'token_uri'     => 'https://oauth2.googleapis.com/token',
    'scope'         => 'https://www.googleapis.com/auth/youtube.readonly',
  ];
}

function oauth_authorize_url(): string {
  $c = load_credentials();
  $params = [
    'client_id'     => $c['client_id'],
    'redirect_uri'  => $c['redirect_uri'],
    'response_type' => 'code',
    'scope'         => $c['scope'],
    'access_type'   => 'offline',
    'prompt'        => 'consent select_account',
  ];
  return $c['auth_uri'] . '?' . http_build_query($params);
}

function http_post_form(string $url, array $data): array {
  $ch = curl_init($url);
  curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST           => true,
    CURLOPT_HTTPHEADER     => ['Content-Type: application/x-www-form-urlencoded'],
    CURLOPT_POSTFIELDS     => http_build_query($data),
    CURLOPT_TIMEOUT        => 25,
  ]);
  $resp = curl_exec($ch);
  if ($resp === false) die("HTTP error: " . curl_error($ch));
  $code = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
  curl_close($ch);
  $json = json_decode($resp, true);
  if ($code >= 400) die("OAuth error ($code): " . htmlspecialchars($resp));
  return $json ?? [];
}

function http_get_bearer(string $url, string $accessToken): array {
  $ch = curl_init($url);
  curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $accessToken],
    CURLOPT_TIMEOUT        => 25,
  ]);
  $resp = curl_exec($ch);
  if ($resp === false) die("HTTP error: " . curl_error($ch));
  $code = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
  curl_close($ch);
  // Επιστρέφουμε ό,τι πήραμε
  return json_decode($resp, true) ?? [];
}

function oauth_exchange_code(string $code): void {
  $c = load_credentials();
  $token = http_post_form($c['token_uri'], [
    'code'          => $code,
    'client_id'     => $c['client_id'],
    'client_secret' => $c['client_secret'],
    'redirect_uri'  => $c['redirect_uri'],
    'grant_type'    => 'authorization_code',
  ]);
  if (!empty($token['access_token'])) {
    $_SESSION['yt_token'] = [
      'access_token'  => $token['access_token'],
      'expires_in'    => $token['expires_in'] ?? 3600,
      'refresh_token' => $token['refresh_token'] ?? ($_SESSION['yt_token']['refresh_token'] ?? null),
      'created'       => time(),
    ];
  } else {
    die("Δεν λάβαμε access_token από την Google.");
  }
}

function oauth_refresh_if_needed(): void {
  if (empty($_SESSION['yt_token']['access_token'])) return;
  $t =& $_SESSION['yt_token'];
  $expiresAt = ($t['created'] ?? 0) + ($t['expires_in'] ?? 0) - 30;
  if (time() < $expiresAt) return;
  if (empty($t['refresh_token'])) return;
  $c = load_credentials();
  $new = http_post_form($c['token_uri'], [
    'client_id'     => $c['client_id'],
    'client_secret' => $c['client_secret'],
    'refresh_token' => $t['refresh_token'],
    'grant_type'    => 'refresh_token',
  ]);
  if (!empty($new['access_token'])) {
    $t['access_token'] = $new['access_token'];
    $t['expires_in']   = $new['expires_in'] ?? 3600;
    $t['created']      = time();
  }
}

function extract_youtube_id(string $url): string {
  $p = parse_url($url);
  if (!empty($p['host'])) {
    if (strpos($p['host'], 'youtu.be') !== false) {
      return trim($p['path'] ?? '', '/');
    }
    if (strpos($p['host'], 'youtube.com') !== false) {
      if (!empty($p['query'])) {
        parse_str($p['query'], $q);
        if (!empty($q['v'])) return $q['v'];
      }
      if (!empty($p['path']) && preg_match('~^/shorts/([^/]+)~', $p['path'], $m)) {
        return $m[1];
      }
    }
  }
  return '';
}

/* ACTION ROUTING */
$action  = $_GET['action'] ?? '';
$message = "";

/* Early-gate για OAuth */
if ($action === 'search' && empty($_SESSION['yt_token']['access_token'])) {
  header('Location: ' . oauth_authorize_url());
  exit;
}

/* Δημιουργία λίστας */
if ($action === "create" && $_SERVER["REQUEST_METHOD"] === "POST") {
  $title       = mysqli_real_escape_string($conn, $_POST['title'] ?? '');
  $description = mysqli_real_escape_string($conn, $_POST['description'] ?? '');
  $is_public   = isset($_POST['is_public']) ? 1 : 0;

  $sql = "INSERT INTO lists (user_id, title, description, is_public)
          VALUES ('$current_user_id', '$title', '$description', '$is_public')";
  $message = mysqli_query($conn, $sql) ? "✅ Η λίστα δημιουργήθηκε!" : "❌ Σφάλμα: " . mysqli_error($conn);
}

/* Προσθήκη video */
if ($action === "add_item" && $_SERVER["REQUEST_METHOD"] === "POST") {
  $list_id    = (int)($_POST['list_id'] ?? 0);
  $title      = mysqli_real_escape_string($conn, $_POST['title'] ?? '');
  $youtube_url= mysqli_real_escape_string($conn, $_POST['youtube_url'] ?? '');
  $youtube_id = mysqli_real_escape_string($conn, $_POST['youtube_id'] ?? extract_youtube_id($youtube_url));

  if ($list_id > 0 && $title !== '' && $youtube_url !== '') {
    $sql = "INSERT INTO list_items (list_id, user_id, title, youtube_url, youtube_id)
            VALUES ($list_id, $current_user_id, '$title', '$youtube_url', '$youtube_id')";
    $message = mysqli_query($conn, $sql) ? "✅ Το video προστέθηκε!" : "❌ Σφάλμα: " . mysqli_error($conn);
  } else {
    $message = "❌ Συμπλήρωσε σωστά τα πεδία.";
  }
}

/* OAuth callback */
if ($action === 'oauth2callback') {
  if (isset($_GET['code'])) {
    oauth_exchange_code($_GET['code']);
  }

  header("Location: lists.php?action=search");
  exit;
}

/* HTML */
?>
<!doctype html>
<html lang="el" data-theme="light">
<head>
  <meta charset="UTF-8">
  <title>Διαχείριση Λιστών</title>
  <link rel="stylesheet" href="styles.css">
  <style>
    .msg { margin:10px 0; padding:8px; background:var(--surface); border:1px solid var(--border); border-radius:10px; }
    form { margin:15px 0; padding:10px; border:1px solid var(--border); border-radius:10px; }
    input, textarea, select { margin:5px 0; width:min(520px, 95%); }
    .grid { display:grid; gap:12px; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); }
    .cardy { border:1px solid var(--border); border-radius:12px; padding:10px; background:var(--bg); }
    img { max-width:100%; height:auto; display:block; }
    .btn { display:inline-block; padding:6px 10px; border:1px solid var(--border); border-radius:8px; text-decoration:none; }
  </style>
</head>
<body>
<header class="site-header">
  <a href="html1.html" class="logo">Σελίδα Αναπαραγωγής Περιεχομένου Ροής</a>
  <nav class="nav">
    <a href="html1.html">Σκοπός &amp; Εγγραφή</a>
    <a href="help.html">Βοήθεια</a>
    <a href="profile.html">Προφίλ</a>
  </nav>
  <button id="theme-toggle" class="theme-toggle" aria-pressed="false" title="Εναλλαγή θέματος">
    <span class="icon"></span><span class="label">Theme</span>
  </button>
</header>

<main class="container">
  <h1>Διαχείριση Λιστών</h1>

  <?php if ($message): ?>
    <div class="msg"><?= $message ?></div>
  <?php endif; ?>

  <?php if ($action === "create"): ?>
    <h2>Δημιουργία νέας λίστας</h2>
    <form method="POST">
      <label>Τίτλος:<br><input type="text" name="title" required></label><br>
      <label>Περιγραφή:<br><textarea name="description"></textarea></label><br>
      <label><input type="checkbox" name="is_public" checked> Δημόσια</label><br>
      <button type="submit" class="btn">Δημιουργία</button>
    </form>

  <?php elseif ($action === "add_item" && isset($_GET['id']) && $_SERVER["REQUEST_METHOD"] !== "POST"): ?>
    <h2>Προσθήκη Video σε λίστα</h2>
    <form method="POST">
      <input type="hidden" name="list_id" value="<?= (int)$_GET['id'] ?>">
      <label>Τίτλος Video:<br><input type="text" name="title" required></label><br>
      <label>YouTube URL:<br><input type="text" name="youtube_url" placeholder="https://www.youtube.com/watch?v=..." required></label><br>
      <button type="submit" class="btn">Προσθήκη</button>
    </form>
    <p>Ή κάνε <a class="btn" href="lists.php?action=search&amp;id=<?= (int)$_GET['id'] ?>">🔍 Αναζήτηση στο YouTube</a> και πρόσθεσέ το αυτόματα.</p>

  <?php elseif ($action === "view" && isset($_GET['id'])): ?>
    <h2>Προβολή Λίστας</h2>
    <?php
      $list_id = (int)$_GET['id'];
      $res = mysqli_query($conn, "SELECT title, youtube_url, youtube_id FROM list_items WHERE list_id=$list_id ORDER BY created_at DESC");
      if ($res && mysqli_num_rows($res) > 0):
        while ($row = mysqli_fetch_assoc($res)):
          $title   = htmlspecialchars($row['title']);
          $videoId = $row['youtube_id'] ?: extract_youtube_id($row['youtube_url']);
    ?>
      <div style="margin-bottom:1rem">
        <p><strong><?= $title ?></strong></p>
        <?php if ($videoId): ?>
          <iframe width="420" height="315"
                  src="https://www.youtube.com/embed/<?= htmlspecialchars($videoId) ?>"
                  frameborder="0" allowfullscreen></iframe>
        <?php else: ?>
          <a href="<?= htmlspecialchars($row['youtube_url']) ?>" target="_blank">Δες το στο YouTube</a>
        <?php endif; ?>
      </div>
    <?php
        endwhile;
      else:
        echo "<p>Δεν υπάρχουν video.</p>";
      endif;
    ?>

  <?php elseif ($action === "search"): ?>
    <?php
      // Εδώ ΜΟΝΟ αφού περάσει το early redirect
      oauth_refresh_if_needed();

      $q            = isset($_GET['q']) ? trim((string)$_GET['q']) : '';
      $listIdForAdd = isset($_GET['id']) ? (int)$_GET['id'] : 0;

      // λίστες χρήστη (αν δεν δόθηκε id)
      $listsForSelect = [];
      if ($listIdForAdd === 0) {
        $qr = mysqli_query($conn, "SELECT id, title FROM lists WHERE user_id = $current_user_id ORDER BY created_at DESC");
        if ($qr) { while ($r = mysqli_fetch_assoc($qr)) $listsForSelect[] = $r; }
      }

      // κλήση API μόνο αν έχουμε query
      $results = [];
      if ($q !== '') {
        $accessToken = $_SESSION['yt_token']['access_token'];
        $url = 'https://www.googleapis.com/youtube/v3/search?' . http_build_query([
          'part'       => 'id,snippet',
          'q'          => $q,
          'type'       => 'video',
          'maxResults' => 8,
        ]);
        $data = http_get_bearer($url, $accessToken);
        if (isset($data['error']['code']) && (int)$data['error']['code'] === 401) {
          oauth_refresh_if_needed();
          $accessToken = $_SESSION['yt_token']['access_token'] ?? '';
          $data = http_get_bearer($url, $accessToken);
        }
        if (!empty($data['items']) && is_array($data['items'])) {
          foreach ($data['items'] as $it) {
            $vid   = $it['id']['videoId'] ?? '';
            $title = $it['snippet']['title'] ?? '';
            $thumb = $it['snippet']['thumbnails']['medium']['url'] ?? '';
            if ($vid && $title) {
              $results[] = [
                'videoId' => $vid,
                'title'   => $title,
                'thumb'   => $thumb,
                'url'     => "https://www.youtube.com/watch?v=" . $vid,
              ];
            }
          }
        }
      }
    ?>
    <h2>Αναζήτηση στο YouTube</h2>
    <form method="GET" class="card">
      <input type="hidden" name="action" value="search">
      <?php if ($listIdForAdd > 0): ?>
        <input type="hidden" name="id" value="<?= $listIdForAdd ?>">
        <p>Προσθήκη σε λίστα ID <strong><?= $listIdForAdd ?></strong>.</p>
      <?php else: ?>
        <label>Λίστα για προσθήκη:
          <select name="id" required>
            <option value="">-- επίλεξε λίστα --</option>
            <?php foreach ($listsForSelect as $L): ?>
              <option value="<?= (int)$L['id'] ?>"><?= htmlspecialchars($L['title']) ?> (#<?= (int)$L['id'] ?>)</option>
            <?php endforeach; ?>
          </select>
        </label><br>
      <?php endif; ?>
      <label>Όρος αναζήτησης:
        <input type="text" name="q" value="<?= htmlspecialchars($q) ?>" placeholder="π.χ. php tutorial" required>
      </label>
      <button type="submit" class="btn">Αναζήτηση</button>
    </form>

    <?php if ($q !== ''): ?>
      <h3>Αποτελέσματα</h3>
      <div class="grid">
        <?php foreach ($results as $r): ?>
          <div class="cardy">
            <?php if ($r['thumb']): ?><img src="<?= htmlspecialchars($r['thumb']) ?>" alt="thumbnail"><?php endif; ?>
            <p><strong><?= htmlspecialchars($r['title']) ?></strong></p>
            <form method="POST" action="lists.php?action=add_item" style="margin-top:6px">
              <input type="hidden" name="list_id" value="<?= $listIdForAdd > 0 ? $listIdForAdd : (int)($_GET['id'] ?? 0) ?>">
              <input type="hidden" name="title" value="<?= htmlspecialchars($r['title']) ?>">
              <input type="hidden" name="youtube_url" value="<?= htmlspecialchars($r['url']) ?>">
              <input type="hidden" name="youtube_id" value="<?= htmlspecialchars($r['videoId']) ?>">
              <button type="submit" class="btn">➕ Προσθήκη στη λίστα</button>
            </form>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

  <?php else: ?>
    <h2>Επιλογές</h2>
    <ul>
      <li><a class="btn" href="lists.php?action=create">➕ Δημιουργία λίστας</a></li>
      <li><a class="btn" href="lists.php?action=add_item&amp;id=1">🎬 Προσθήκη video (λίστα #1)</a></li>
      <li><a class="btn" href="lists.php?action=view&amp;id=1">📂 Προβολή λίστας (λίστα #1)</a></li>
      <li><a class="btn" href="lists.php?action=search&amp;id=1">🔍 Αναζήτηση στο YouTube → λίστα #1</a></li>
    </ul>
  <?php endif; ?>

  <p style="margin-top:1rem"><a class="btn" href="profile.html">🔙 Πίσω στο προφίλ</a></p>
</main>

<script>
const btn=document.querySelector('#theme-toggle');
if(btn){
  const root=document.documentElement;
  function setTheme(t){root.setAttribute('data-theme',t);document.cookie="theme="+t+";path=/;max-age=31536000";btn.setAttribute('aria-pressed',t==='dark');}
  const m=document.cookie.match(/(?:^|;\\s*)theme=(dark|light)/); if(m) setTheme(m[1]);
  btn.addEventListener('click',()=>{const cur=root.getAttribute('data-theme')||'light'; setTheme(cur==='light'?'dark':'light');});
}
</script>
<?php ob_end_flush(); // αφήνει να σταλεί πλέον το output ?>
</body>
</html>

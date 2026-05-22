<?php
// dashboard.php - Main library dashboard (authenticated users only)
require_once 'session.php';
require_once 'db.php';

requireLogin(); // Redirect to login if not authenticated

$currentUser = getUsername();
$flash = getFlash();

// Handle Add Book
$addError = '';
$addSuccess = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_book') {
    $title  = trim($_POST['title']  ?? '');
    $author = trim($_POST['author'] ?? '');
    $genre  = trim($_POST['genre']  ?? '');
    $year   = trim($_POST['year']   ?? '');

    if (empty($title) || empty($author)) {
        $addError = 'Title and Author are required fields.';
    } elseif (!empty($year) && (!is_numeric($year) || $year < 1000 || $year > (int)date('Y') + 1)) {
        $addError = 'Please enter a valid publication year.';
    } else {
        try {
            $stmt = $pdo->prepare(
                "INSERT INTO books (title, author, genre, year, added_by) VALUES (?, ?, ?, ?, ?)"
            );
            $stmt->execute([$title, $author, $genre ?: null, $year ?: null, getUserId()]);
            $addSuccess = "\"" . htmlspecialchars($title) . "\" has been added to the library!";
        } catch (PDOException $e) {
            $addError = 'Failed to add book. Please try again.';
        }
    }
}

// Handle Search
$searchQuery = trim($_GET['q'] ?? '');
$searchResults = [];

if (!empty($searchQuery)) {
    try {
        $like = '%' . $searchQuery . '%';
        $stmt = $pdo->prepare(
            "SELECT b.*, u.username AS added_by_name
             FROM books b
             LEFT JOIN users u ON b.added_by = u.id
             WHERE b.title LIKE ? OR b.author LIKE ? OR b.genre LIKE ?
             ORDER BY b.created_at DESC"
        );
        $stmt->execute([$like, $like, $like]);
        $searchResults = $stmt->fetchAll();
    } catch (PDOException $e) {
        // fail silently — results stay empty
    }
}

// Load all books (paginate if needed)
try {
    $stmt = $pdo->prepare(
        "SELECT b.*, u.username AS added_by_name
         FROM books b
         LEFT JOIN users u ON b.added_by = u.id
         ORDER BY b.created_at DESC
         LIMIT 50"
    );
    $stmt->execute();
    $allBooks = $stmt->fetchAll();
} catch (PDOException $e) {
    $allBooks = [];
}

$displayBooks = !empty($searchQuery) ? $searchResults : $allBooks;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard – BookVault</title>
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700&family=DM+Sans:wght@400;500;600&display=swap" rel="stylesheet">
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

        :root {
            --bg:        #0f0e0c;
            --surface:   #141310;
            --card:      #1a1915;
            --card2:     #1f1e19;
            --border:    #2e2c27;
            --gold:      #c9a84c;
            --gold-dim:  #7a6430;
            --text:      #e8e3d8;
            --muted:     #7a776e;
            --danger:    #c0392b;
            --danger-bg: #1e0e0d;
            --success:   #27ae60;
            --success-bg:#0d1e14;
        }

        body {
            min-height: 100vh;
            background-color: var(--bg);
            background-image: radial-gradient(ellipse 70% 40% at 50% -5%, rgba(201,168,76,0.08) 0%, transparent 60%);
            font-family: 'DM Sans', sans-serif;
            color: var(--text);
        }

        /* ── NAV ── */
        nav {
            background: var(--surface);
            border-bottom: 1px solid var(--border);
            padding: 0 2rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
            height: 60px;
            position: sticky; top: 0; z-index: 100;
            backdrop-filter: blur(12px);
        }

        .nav-brand {
            display: flex; align-items: center; gap: 0.6rem;
            font-family: 'Playfair Display', serif;
            font-size: 1.2rem;
            color: var(--text);
            text-decoration: none;
        }

        .nav-brand span { font-size: 1.3rem; }

        .nav-right {
            display: flex; align-items: center; gap: 1.2rem;
        }

        .user-badge {
            font-size: 0.82rem;
            color: var(--muted);
            background: var(--card);
            border: 1px solid var(--border);
            padding: 0.35rem 0.75rem;
            border-radius: 999px;
        }

        .user-badge strong { color: var(--gold); }

        .btn-logout {
            font-size: 0.82rem;
            font-family: 'DM Sans', sans-serif;
            color: var(--muted);
            background: none;
            border: 1px solid var(--border);
            padding: 0.35rem 0.85rem;
            border-radius: 999px;
            cursor: pointer;
            transition: color 0.2s, border-color 0.2s;
            text-decoration: none;
        }

        .btn-logout:hover { color: #e88; border-color: rgba(192,57,43,0.5); }

        /* ── LAYOUT ── */
        .container {
            max-width: 1100px;
            margin: 0 auto;
            padding: 2.5rem 1.5rem;
            display: grid;
            grid-template-columns: 340px 1fr;
            gap: 2rem;
            align-items: start;
        }

        @media (max-width: 768px) {
            .container { grid-template-columns: 1fr; }
        }

        /* ── CARDS ── */
        .panel {
            background: var(--card);
            border: 1px solid var(--border);
            border-radius: 16px;
            padding: 1.75rem;
        }

        .panel-title {
            font-family: 'Playfair Display', serif;
            font-size: 1.1rem;
            margin-bottom: 1.25rem;
            padding-bottom: 0.85rem;
            border-bottom: 1px solid var(--border);
            display: flex; align-items: center; gap: 0.5rem;
        }

        /* ── FORM ── */
        .form-group { margin-bottom: 1rem; }

        label {
            display: block;
            font-size: 0.78rem;
            font-weight: 500;
            color: var(--muted);
            margin-bottom: 0.4rem;
            letter-spacing: 0.05em;
            text-transform: uppercase;
        }

        input[type="text"],
        input[type="number"],
        select {
            width: 100%;
            padding: 0.7rem 0.9rem;
            background: var(--bg);
            border: 1px solid var(--border);
            border-radius: 9px;
            color: var(--text);
            font-family: 'DM Sans', sans-serif;
            font-size: 0.9rem;
            outline: none;
            transition: border-color 0.2s, box-shadow 0.2s;
        }

        input:focus, select:focus {
            border-color: var(--gold-dim);
            box-shadow: 0 0 0 3px rgba(201,168,76,0.1);
        }

        input::placeholder { color: var(--muted); opacity: 0.5; }

        select option { background: var(--card); }

        .btn-primary {
            display: block; width: 100%;
            padding: 0.8rem;
            background: linear-gradient(135deg, var(--gold-dim), var(--gold));
            color: #0f0e0c;
            border: none; border-radius: 9px;
            font-family: 'DM Sans', sans-serif;
            font-size: 0.9rem; font-weight: 600;
            cursor: pointer; letter-spacing: 0.02em;
            transition: opacity 0.2s, transform 0.15s;
            margin-top: 0.5rem;
        }

        .btn-primary:hover  { opacity: 0.9; transform: translateY(-1px); }
        .btn-primary:active { transform: translateY(0); }

        .alert {
            padding: 0.75rem 1rem;
            border-radius: 9px;
            font-size: 0.85rem;
            margin-bottom: 1rem;
        }

        .alert-error   { background: var(--danger-bg);  border: 1px solid rgba(192,57,43,0.35); color: #e88; }
        .alert-success { background: var(--success-bg); border: 1px solid rgba(39,174,96,0.3);  color: #6ddd95; }

        /* ── SEARCH ── */
        .search-bar {
            display: flex; gap: 0.5rem;
            margin-bottom: 1.5rem;
        }

        .search-bar input {
            flex: 1;
            padding: 0.75rem 1rem;
            background: var(--card);
            border: 1px solid var(--border);
            border-radius: 10px;
            color: var(--text);
            font-family: 'DM Sans', sans-serif;
            font-size: 0.9rem;
            outline: none;
            transition: border-color 0.2s;
        }

        .search-bar input:focus { border-color: var(--gold-dim); }
        .search-bar input::placeholder { color: var(--muted); opacity: 0.5; }

        .btn-search {
            padding: 0.75rem 1.25rem;
            background: var(--gold-dim);
            color: var(--text);
            border: none; border-radius: 10px;
            font-family: 'DM Sans', sans-serif;
            font-size: 0.9rem; font-weight: 500;
            cursor: pointer;
            transition: background 0.2s;
        }

        .btn-search:hover { background: var(--gold); color: #0f0e0c; }

        /* ── BOOK TABLE ── */
        .books-header {
            font-family: 'Playfair Display', serif;
            font-size: 1.1rem;
            margin-bottom: 1rem;
            display: flex; align-items: center; justify-content: space-between;
        }

        .count-badge {
            font-family: 'DM Sans', sans-serif;
            font-size: 0.78rem;
            background: var(--card);
            border: 1px solid var(--border);
            padding: 0.2rem 0.6rem;
            border-radius: 999px;
            color: var(--muted);
        }

        table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.88rem;
        }

        thead th {
            text-align: left;
            padding: 0.6rem 0.9rem;
            font-size: 0.75rem;
            font-weight: 500;
            color: var(--muted);
            letter-spacing: 0.06em;
            text-transform: uppercase;
            border-bottom: 1px solid var(--border);
        }

        tbody tr {
            border-bottom: 1px solid rgba(46,44,39,0.6);
            transition: background 0.15s;
        }

        tbody tr:last-child { border-bottom: none; }
        tbody tr:hover { background: var(--card2); }

        tbody td {
            padding: 0.8rem 0.9rem;
            color: var(--text);
            vertical-align: middle;
        }

        .td-title { font-weight: 500; }
        .td-author { color: var(--muted); }
        .td-genre {
            display: inline-block;
            font-size: 0.75rem;
            background: rgba(201,168,76,0.1);
            border: 1px solid rgba(201,168,76,0.2);
            color: var(--gold);
            padding: 0.15rem 0.55rem;
            border-radius: 999px;
        }

        .td-added {
            font-size: 0.8rem;
            color: var(--muted);
        }

        .empty-state {
            text-align: center;
            padding: 3rem 1rem;
            color: var(--muted);
        }

        .empty-state .icon { font-size: 2.5rem; margin-bottom: 0.75rem; }
        .empty-state p { font-size: 0.9rem; }

        .search-context {
            font-size: 0.83rem;
            color: var(--muted);
            margin-bottom: 1rem;
        }

        .search-context a {
            color: var(--gold);
            text-decoration: none;
        }
    </style>
</head>
<body>

<!-- Navigation -->
<nav>
    <a href="dashboard.php" class="nav-brand">
        <span>📚</span> BookVault
    </a>
    <div class="nav-right">
        <span class="user-badge">Logged in as <strong><?= htmlspecialchars($currentUser) ?></strong></span>
        <a href="logout.php" class="btn-logout">Logout</a>
    </div>
</nav>

<!-- Main Content -->
<div class="container">

    <!-- LEFT: Add Book Form -->
    <div>
        <div class="panel">
            <div class="panel-title">➕ Add New Book</div>

            <?php if (!empty($addError)): ?>
                <div class="alert alert-error">⚠ <?= htmlspecialchars($addError) ?></div>
            <?php endif; ?>

            <?php if (!empty($addSuccess)): ?>
                <div class="alert alert-success">✓ <?= $addSuccess ?></div>
            <?php endif; ?>

            <form method="POST" action="dashboard.php" novalidate>
                <input type="hidden" name="action" value="add_book">

                <div class="form-group">
                    <label for="title">Book Title *</label>
                    <input type="text" id="title" name="title" placeholder="e.g. The Great Gatsby" required>
                </div>

                <div class="form-group">
                    <label for="author">Author *</label>
                    <input type="text" id="author" name="author" placeholder="e.g. F. Scott Fitzgerald" required>
                </div>

                <div class="form-group">
                    <label for="genre">Genre</label>
                    <select id="genre" name="genre">
                        <option value="">— Select genre —</option>
                        <option>Fiction</option>
                        <option>Non-Fiction</option>
                        <option>Science Fiction</option>
                        <option>Fantasy</option>
                        <option>Mystery</option>
                        <option>Horror</option>
                        <option>Romance</option>
                        <option>Biography</option>
                        <option>History</option>
                        <option>Self-Help</option>
                        <option>Children</option>
                        <option>Other</option>
                    </select>
                </div>

                <div class="form-group">
                    <label for="year">Publication Year</label>
                    <input type="number" id="year" name="year" placeholder="e.g. 1925" min="1000" max="<?= date('Y') + 1 ?>">
                </div>

                <button type="submit" class="btn-primary">Add to Library</button>
            </form>
        </div>
    </div>

    <!-- RIGHT: Book List -->
    <div>
        <!-- Search Bar -->
        <form method="GET" action="dashboard.php" class="search-bar">
            <input
                type="text"
                name="q"
                placeholder="Search by title, author, or genre…"
                value="<?= htmlspecialchars($searchQuery) ?>"
            >
            <button type="submit" class="btn-search">Search</button>
        </form>

        <!-- Results Header -->
        <div class="books-header">
            <?php if (!empty($searchQuery)): ?>
                <span>Search Results</span>
            <?php else: ?>
                <span>All Books</span>
            <?php endif; ?>
            <span class="count-badge"><?= count($displayBooks) ?> book<?= count($displayBooks) !== 1 ? 's' : '' ?></span>
        </div>

        <?php if (!empty($searchQuery)): ?>
            <p class="search-context">
                Showing results for "<strong><?= htmlspecialchars($searchQuery) ?></strong>"
                — <a href="dashboard.php">Clear search</a>
            </p>
        <?php endif; ?>

        <div class="panel" style="padding: 0; overflow: hidden;">
            <?php if (empty($displayBooks)): ?>
                <div class="empty-state">
                    <div class="icon"><?= !empty($searchQuery) ? '🔍' : '📖' ?></div>
                    <p><?= !empty($searchQuery)
                        ? 'No books matched "' . htmlspecialchars($searchQuery) . '".'
                        : 'No books in the library yet. Add the first one!' ?></p>
                </div>
            <?php else: ?>
                <table>
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Title</th>
                            <th>Author</th>
                            <th>Genre</th>
                            <th>Year</th>
                            <th>Added By</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($displayBooks as $i => $book): ?>
                            <tr>
                                <td class="td-author"><?= $i + 1 ?></td>
                                <td class="td-title"><?= htmlspecialchars($book['title']) ?></td>
                                <td class="td-author"><?= htmlspecialchars($book['author']) ?></td>
                                <td>
                                    <?php if (!empty($book['genre'])): ?>
                                        <span class="td-genre"><?= htmlspecialchars($book['genre']) ?></span>
                                    <?php else: ?>
                                        <span class="td-author">—</span>
                                    <?php endif; ?>
                                </td>
                                <td class="td-author"><?= htmlspecialchars($book['year'] ?? '—') ?></td>
                                <td class="td-added"><?= htmlspecialchars($book['added_by_name'] ?? 'Unknown') ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </div>

</div><!-- /container -->
</body>
</html>

<?php
session_start();

// Constants
define('BASE_DIR', './files');
define('MAX_FILE_SIZE', 30 * 1024 * 1024); // 30MB
define('USERNAME', 'admin');
define('PASSWORD', 'admin123');
define('LOG_FILE', 'filemanager.log');

// Ensure base directory exists
if (!is_dir(BASE_DIR)) {
    mkdir(BASE_DIR, 0755, true);
}

// CSRF Token functions
function generate_csrf_token() {
    if (!isset($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function validate_csrf_token($token) {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

// Logging function
function log_action($action, $details = '') {
    $log_entry = date('Y-m-d H:i:s') . " - $action - $details - IP: " . $_SERVER['REMOTE_ADDR'] . "\n";
    file_put_contents(LOG_FILE, $log_entry, FILE_APPEND);
}

// Sanitize path to prevent directory traversal
function sanitize_path($path) {
    $path = str_replace(['../', '..\\'], '', $path);
    return $path;
}

// Authentication check
if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    // Handle login
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login'])) {
        if ($_POST['username'] === USERNAME && $_POST['password'] === PASSWORD) {
            $_SESSION['logged_in'] = true;
            log_action('Login', 'Successful');
            header('Location: ' . $_SERVER['PHP_SELF']);
            exit;
        } else {
            $error = 'Invalid credentials';
            log_action('Login', 'Failed');
        }
    }
    // Login form
    ?>
    <!DOCTYPE html>
    <html>
    <head>
        <title>File Manager - Login</title>
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <style>
            body { font-family: Arial, sans-serif; margin: 20px; font-size: 16px; }
            form { max-width: 300px; margin: auto; }
            input { display: block; width: 100%; margin: 10px 0; padding: 12px; box-sizing: border-box; }
            button { padding: 12px; background: #007bff; color: white; border: none; cursor: pointer; width: 100%; font-size: 16px; }
            @media (max-width: 600px) {
                body { margin: 10px; }
                form { max-width: 100%; }
            }
        </style>
    </head>
    <body>
        <h1>Login to File Manager</h1>
        <?php if (isset($error)) echo "<p style='color:red;'>$error</p>"; ?>
        <form method="post">
            <input type="text" name="username" placeholder="Username" required>
            <input type="password" name="password" placeholder="Password" required>
            <button type="submit" name="login">Login</button>
        </form>
    </body>
    </html>
    <?php
    exit;
}

// Logout
if (isset($_GET['logout'])) {
    session_destroy();
    header('Location: ' . $_SERVER['PHP_SELF']);
    exit;
}

// Get current directory
$current_dir = isset($_GET['dir']) ? sanitize_path($_GET['dir']) : '';
$full_path = realpath(BASE_DIR . '/' . $current_dir);

// Security: Ensure path is within base directory
if (strpos($full_path, realpath(BASE_DIR)) !== 0) {
    die('Access denied');
}

// Handle actions
$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validate_csrf_token($_POST['csrf_token'] ?? '')) {
        $message = 'CSRF token invalid';
    } else {
        // Handle upload
        if (isset($_FILES['upload'])) {
            $file = $_FILES['upload'];
            if ($file['error'] === UPLOAD_ERR_OK) {
                if ($file['size'] > MAX_FILE_SIZE) {
                    $message = 'File too large';
                } else {
                    $target = $full_path . '/' . basename($file['name']);
                    if (move_uploaded_file($file['tmp_name'], $target)) {
                        $message = 'File uploaded successfully';
                        log_action('Upload', basename($file['name']));
                    } else {
                        $message = 'Upload failed';
                    }
                }
            } else {
                $message = 'Upload error';
            }
        }
        // Handle create directory
        if (isset($_POST['create_dir'])) {
            $new_dir = sanitize_path($_POST['new_dir']);
            if ($new_dir && !is_dir($full_path . '/' . $new_dir)) {
                if (mkdir($full_path . '/' . $new_dir)) {
                    $message = 'Directory created';
                    log_action('Create Directory', $new_dir);
                } else {
                    $message = 'Failed to create directory';
                }
            } else {
                $message = 'Invalid directory name or already exists';
            }
        }
        // Handle delete
        if (isset($_POST['delete_item'])) {
            $item = sanitize_path($_POST['delete_item']);
            $item_path = $full_path . '/' . $item;
            if (is_dir($item_path)) {
                if (rmdir($item_path)) {
                    $message = 'Directory deleted';
                    log_action('Delete Directory', $item);
                } else {
                    $message = 'Failed to delete directory (not empty?)';
                }
            } else {
                if (unlink($item_path)) {
                    $message = 'File deleted';
                    log_action('Delete File', $item);
                } else {
                    $message = 'Failed to delete file';
                }
            }
        }
        // Handle rename
        if (isset($_POST['rename'])) {
            $old_name = sanitize_path($_POST['old_name']);
            $new_name = sanitize_path($_POST['new_name']);
            $old_path = $full_path . '/' . $old_name;
            $new_path = $full_path . '/' . $new_name;
            if (rename($old_path, $new_path)) {
                $message = 'Renamed successfully';
                log_action('Rename', "$old_name to $new_name");
            } else {
                $message = 'Rename failed';
            }
        }
    }
}

// Handle download
if (isset($_GET['download'])) {
    $file = sanitize_path($_GET['download']);
    $file_path = realpath(BASE_DIR . '/' . $file);
    if (strpos($file_path, realpath(BASE_DIR)) === 0 && is_file($file_path)) {
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="' . basename($file_path) . '"');
        header('Content-Length: ' . filesize($file_path));
        readfile($file_path);
        log_action('Download', basename($file_path));
        exit;
    } else {
        $message = 'Download failed';
    }
}

// List files and directories
$items = scandir($full_path);
$files = [];
$dirs = [];
foreach ($items as $item) {
    if ($item === '.' || $item === '..') continue;
    $item_path = $full_path . '/' . $item;
    if (is_dir($item_path)) {
        $dirs[] = $item;
    } else {
        $files[] = $item;
    }
}

// Pagination (simple, for large directories)
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$per_page = 20;
$all_items = array_merge($dirs, $files);
$total_items = count($all_items);
$total_pages = ceil($total_items / $per_page);
$offset = ($page - 1) * $per_page;
$paged_items = array_slice($all_items, $offset, $per_page);

// Breadcrumbs
$breadcrumb = [];
$parts = explode('/', trim($current_dir, '/'));
$path = '';
foreach ($parts as $part) {
    if ($part) {
        $path .= '/' . $part;
        $breadcrumb[] = ['name' => $part, 'path' => $path];
    }
}

// HTML Output
?>
<!DOCTYPE html>
<html>
<head>
    <title>File Manager</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <style>
        body { font-family: Arial, sans-serif; margin: 10px; font-size: 16px; }
        .breadcrumb { margin-bottom: 20px; overflow-x: auto; white-space: nowrap; }
        .breadcrumb a { color: #007bff; text-decoration: none; padding: 5px; }
        table { width: 100%; border-collapse: collapse; font-size: 14px; }
        th, td { border: 1px solid #ddd; padding: 8px; text-align: left; }
        th { background: #f2f2f2; }
        .actions { white-space: nowrap; }
        .message { color: green; }
        .error { color: red; }
        form { margin: 20px 0; }
        input, button { padding: 10px; font-size: 16px; }
        button { background: #007bff; color: white; border: none; cursor: pointer; min-width: 100px; }
        .mobile-actions { display: none; }
        @media (max-width: 768px) {
            body { margin: 5px; }
            table { font-size: 12px; }
            th, td { padding: 5px; }
            .actions { display: none; }
            .mobile-actions { display: block; }
            .mobile-actions a { display: inline-block; margin: 2px; padding: 5px 10px; background: #007bff; color: white; text-decoration: none; border-radius: 3px; }
            .breadcrumb a { padding: 2px; }
            form { display: flex; flex-direction: column; }
            input { margin-bottom: 10px; }
            button { align-self: flex-start; }
        }
        @media (max-width: 480px) {
            h1 { font-size: 24px; }
            table { overflow-x: auto; display: block; }
            .breadcrumb { font-size: 14px; }
        }
    </style>
</head>
<body>
    <h1>File Manager</h1>
    <a href="?logout">Logout</a>
    <div class="breadcrumb">
        <a href="?">Home</a>
        <?php foreach ($breadcrumb as $crumb): ?>
            / <a href="?dir=<?= urlencode($crumb['path']) ?>"><?= htmlspecialchars($crumb['name']) ?></a>
        <?php endforeach; ?>
    </div>
    <?php if ($message): ?>
        <p class="<?= strpos($message, 'Error') === 0 || strpos($message, 'Failed') !== false || strpos($message, 'invalid') !== false ? 'error' : 'message' ?>"><?= htmlspecialchars($message) ?></p>
    <?php endif; ?>

    <!-- Upload Form -->
    <form method="post" enctype="multipart/form-data">
        <input type="hidden" name="csrf_token" value="<?= generate_csrf_token() ?>">
        <input type="file" name="upload" multiple>
        <button type="submit">Upload</button>
    </form>

    <!-- Create Directory Form -->
    <form method="post">
        <input type="hidden" name="csrf_token" value="<?= generate_csrf_token() ?>">
        <input type="text" name="new_dir" placeholder="New directory name" required>
        <button type="submit" name="create_dir">Create Directory</button>
    </form>

    <!-- File List -->
    <table>
        <tr>
            <th>Name</th>
            <th>Type</th>
            <th>Size</th>
            <th>Modified</th>
            <th>Actions</th>
            <th class="mobile-actions">Actions</th>
        </tr>
        <?php foreach ($paged_items as $item): ?>
            <?php
            $item_path = $full_path . '/' . $item;
            $is_dir = is_dir($item_path);
            $size = $is_dir ? '-' : filesize($item_path);
            $modified = date('Y-m-d H:i:s', filemtime($item_path));
            ?>
            <tr>
                <td>
                    <?php if ($is_dir): ?>
                        <a href="?dir=<?= urlencode($current_dir . '/' . $item) ?>"><?= htmlspecialchars($item) ?></a>
                    <?php else: ?>
                        <?= htmlspecialchars($item) ?>
                    <?php endif; ?>
                </td>
                <td><?= $is_dir ? 'Directory' : 'File' ?></td>
                <td><?= $size === '-' ? '-' : number_format($size) . ' bytes' ?></td>
                <td><?= $modified ?></td>
                <td class="actions">
                    <?php if (!$is_dir): ?>
                        <a href="?download=<?= urlencode($current_dir . '/' . $item) ?>">Download</a>
                    <?php endif; ?>
                    <a href="#" onclick="renameItem('<?= htmlspecialchars(addslashes($item)) ?>')">Rename</a>
                    <a href="#" onclick="deleteItem('<?= htmlspecialchars(addslashes($item)) ?>', <?= $is_dir ? 'true' : 'false' ?>)">Delete</a>
                </td>
                <td class="mobile-actions">
                    <?php if (!$is_dir): ?>
                        <a href="?download=<?= urlencode($current_dir . '/' . $item) ?>">DL</a>
                    <?php endif; ?>
                    <a href="#" onclick="renameItem('<?= htmlspecialchars(addslashes($item)) ?>')">RN</a>
                    <a href="#" onclick="deleteItem('<?= htmlspecialchars(addslashes($item)) ?>', <?= $is_dir ? 'true' : 'false' ?>)">DEL</a>
                </td>
            </tr>
        <?php endforeach; ?>
    </table>

    <!-- Pagination -->
    <?php if ($total_pages > 1): ?>
        <div>
            <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                <a href="?dir=<?= urlencode($current_dir) ?>&page=<?= $i ?>"><?= $i ?></a>
            <?php endfor; ?>
        </div>
    <?php endif; ?>

    <!-- Rename Form (hidden) -->
    <div id="renameForm" style="display:none; position:fixed; top:50%; left:50%; transform:translate(-50%,-50%); background:white; padding:20px; border:1px solid #ccc; max-width: 90%; width: 300px; box-sizing: border-box;">
        <form method="post">
            <input type="hidden" name="csrf_token" value="<?= generate_csrf_token() ?>">
            <input type="hidden" name="old_name" id="oldName">
            <input type="text" name="new_name" id="newName" required style="width: 100%; padding: 10px; margin-bottom: 10px; box-sizing: border-box;">
            <button type="submit" name="rename" style="padding: 10px; margin-right: 10px;">Rename</button>
            <button type="button" onclick="cancelRename()" style="padding: 10px;">Cancel</button>
        </form>
    </div>

    <!-- Delete Confirmation (hidden) -->
    <div id="deleteConfirm" style="display:none; position:fixed; top:50%; left:50%; transform:translate(-50%,-50%); background:white; padding:20px; border:1px solid #ccc; max-width: 90%; width: 300px; box-sizing: border-box;">
        <p>Are you sure you want to delete <span id="deleteItemName"></span>?</p>
        <form method="post">
            <input type="hidden" name="csrf_token" value="<?= generate_csrf_token() ?>">
            <input type="hidden" name="delete_item" id="deleteItem">
            <button type="submit" style="padding: 10px; margin-right: 10px;">Yes</button>
            <button type="button" onclick="cancelDelete()" style="padding: 10px;">No</button>
        </form>
    </div>

    <script>
        function renameItem(name) {
            document.getElementById('oldName').value = name;
            document.getElementById('newName').value = name;
            document.getElementById('renameForm').style.display = 'block';
        }
        function cancelRename() {
            document.getElementById('renameForm').style.display = 'none';
        }
        function deleteItem(name, isDir) {
            document.getElementById('deleteItemName').textContent = name;
            document.getElementById('deleteItem').value = name;
            document.getElementById('deleteConfirm').style.display = 'block';
        }
        function cancelDelete() {
            document.getElementById('deleteConfirm').style.display = 'none';
        }
    </script>
</body>
</html>
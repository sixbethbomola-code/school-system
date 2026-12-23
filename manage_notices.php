<?php
session_start();
require 'db.php';

if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['admin', 'academic'])) {
    header("Location: index.html");
    exit();
}

$role = $_SESSION['role'];
$posted_by = $_SESSION['full_name'] . " (" . ucfirst($role) . ")";
$message = "";

// 1. POST NEW NOTICE
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['post_notice'])) {
    $title = trim($_POST['title']);
    $notice_msg = trim($_POST['message']);
    $target = $_POST['target_audience'];

    if (!empty($title) && !empty($notice_msg)) {
        $stmt = $conn->prepare("INSERT INTO notices (title, message, target_audience, posted_by) VALUES (?, ?, ?, ?)");
        $stmt->bind_param("ssss", $title, $notice_msg, $target, $posted_by);
        if ($stmt->execute()) {
            $message = "<div class='alert success'>Notice published successfully!</div>";
        } else {
            $message = "<div class='alert error'>Error: " . $conn->error . "</div>";
        }
        $stmt->close();
    }
}

// 2. DELETE NOTICE
if (isset($_GET['delete_id'])) {
    $del_id = intval($_GET['delete_id']);
    $del = $conn->prepare("DELETE FROM notices WHERE id = ?");
    $del->bind_param("i", $del_id);
    if ($del->execute()) {
        $message = "<div class='alert success'>Notice deleted successfully!</div>";
    }
    $del->close();
}

$notices_result = $conn->query("SELECT * FROM notices ORDER BY id DESC");
$back_link = ($role === 'admin') ? 'admin_dashboard.php' : 'academic_dashboard.php';
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Notice Board | Secondary School SMS</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
        body { background-color: lightskyblue; padding: 20px; }
        .container { max-width: 950px; margin: 0 auto; }
        .header-bar {
            background: #1e3c72; color: white; padding: 20px 25px; border-radius: 8px;
            display: flex; justify-content: space-between; align-items: center; margin-bottom: 25px;
        }
        .btn-back { background: #17a2b8; color: white; text-decoration: none; padding: 8px 15px; border-radius: 5px; font-weight: bold; font-size: 14px; }
        .alert { padding: 12px 15px; border-radius: 5px; margin-bottom: 20px; font-size: 14px; }
        .alert.success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .alert.error { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        .card-box { background: white; padding: 25px; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.06); margin-bottom: 25px; }
        .card-box h3 { color: #1e3c72; margin-bottom: 15px; border-bottom: 2px solid #f4f6f9; padding-bottom: 10px; }
        .form-group { margin-bottom: 15px; }
        .form-group label { display: block; margin-bottom: 5px; font-size: 13px; font-weight: 600; color: #333; }
        .form-group input, .form-group select, .form-group textarea {
            width: 100%; padding: 10px; border: 1px solid #ccc; border-radius: 5px; font-size: 14px;
        }
        .btn-submit {
            background: #28a745; color: white; border: none; padding: 12px 25px;
            border-radius: 5px; font-weight: bold; cursor: pointer; font-size: 15px;
        }
        .notice-item {
            border-left: 5px solid #1e3c72; background: #f8f9fa; padding: 15px 20px;
            border-radius: 5px; margin-bottom: 15px; position: relative;
        }
        .notice-item h4 { color: #1e3c72; margin-bottom: 5px; font-size: 17px; }
        .notice-item p { color: #333; font-size: 14px; line-height: 1.5; margin-bottom: 10px; }
        .notice-meta { font-size: 12px; color: #666; display: flex; justify-content: space-between; align-items: center; }
        .badge { padding: 3px 8px; border-radius: 10px; background: #007bff; color: white; font-weight: bold; }
        .btn-del { color: #dc3545; text-decoration: none; font-weight: bold; font-size: 12px; }
    </style>
</head>
<body>

<div class="container">
    <div class="header-bar">
        <div>
            <h2>School Notice Board</h2>
            <p>Publish and manage school announcements</p>
        </div>
        <a href="<?php echo $back_link; ?>" class="btn-back">&larr; Back to Dashboard</a>
    </div>

    <?php echo $message; ?>

    <div class="card-box">
        <h3>Post New Announcement</h3>
        <form method="POST" action="">
            <div class="form-group">
                <label>Notice Title</label>
                <input type="text" name="title" placeholder="e.g., First Term Examination Timetable" required>
            </div>
            <div class="form-group">
                <label>Target Audience</label>
                <select name="target_audience" required>
                    <option value="All">All (Teachers & Students)</option>
                    <option value="Teachers">Teachers Only</option>
                    <option value="Students">Students Only</option>
                </select>
            </div>
            <div class="form-group">
                <label>Announcement Message</label>
                <textarea name="message" rows="4" placeholder="Enter full announcement details here..." required></textarea>
            </div>
            <button type="submit" name="post_notice" class="btn-submit">+ Publish Notice</button>
        </form>
    </div>

    <div class="card-box">
        <h3>Published Announcements</h3>
        <?php if ($notices_result->num_rows > 0): ?>
            <?php while ($row = $notices_result->fetch_assoc()): ?>
                <div class="notice-item">
                    <h4><?php echo htmlspecialchars($row['title']); ?></h4>
                    <p><?php echo nl2br(htmlspecialchars($row['message'])); ?></p>
                    <div class="notice-meta">
                        <span>Posted by: <strong><?php echo htmlspecialchars($row['posted_by']); ?></strong> | Date: <?php echo date('d M Y, H:i', strtotime($row['created_at'])); ?></span>
                        <div>
                            <span class="badge">Audience: <?php echo htmlspecialchars($row['target_audience']); ?></span>
                            <a href="manage_notices.php?delete_id=<?php echo $row['id']; ?>" class="btn-del" style="margin-left:10px;" onclick="return confirm('Delete this notice?');">Delete</a>
                        </div>
                    </div>
                </div>
            <?php endwhile; ?>
        <?php else: ?>
            <p style="text-align:center; color:#777;">No announcements published yet.</p>
        <?php endif; ?>
    </div>
</div>

</body>
</html>

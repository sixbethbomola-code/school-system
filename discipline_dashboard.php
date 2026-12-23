<?php
session_start();
require 'db.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'discipline') {
    header("Location: index.html");
    exit();
}

$recorded_by = $_SESSION['full_name'] . " (Discipline Master)";
$message = "";

// 1. RECORD NEW DISCIPLINE EVENT
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['add_record'])) {
    $student_id = intval($_POST['student_id']);
    $record_type = $_POST['record_type'];
    $description = trim($_POST['description']);
    $action_taken = trim($_POST['action_taken']);
    $record_date = $_POST['record_date'];

    if (!empty($description) && !empty($action_taken)) {
        $stmt = $conn->prepare("INSERT INTO discipline (student_id, record_type, description, action_taken, recorded_by, record_date) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("isssss", $student_id, $record_type, $description, $action_taken, $recorded_by, $record_date);
        if ($stmt->execute()) {
            $message = "<div class='alert success'>Discipline record saved successfully!</div>";
        } else {
            $message = "<div class='alert error'>Error: " . $conn->error . "</div>";
        }
        $stmt->close();
    }
}

// 2. UPDATE DISCIPLINE RECORD (EDIT)
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['update_record'])) {
    $rec_id = intval($_POST['record_id']);
    $record_type = $_POST['record_type'];
    $description = trim($_POST['description']);
    $action_taken = trim($_POST['action_taken']);
    $record_date = $_POST['record_date'];

    $upd = $conn->prepare("UPDATE discipline SET record_type = ?, description = ?, action_taken = ?, record_date = ? WHERE id = ?");
    $upd->bind_param("ssssi", $record_type, $description, $action_taken, $record_date, $rec_id);
    if ($upd->execute()) {
        $message = "<div class='alert success'>Discipline record updated successfully!</div>";
    }
    $upd->close();
}

// 3. DELETE DISCIPLINE RECORD
if (isset($_GET['delete_id'])) {
    $del_id = intval($_GET['delete_id']);
    $del = $conn->prepare("DELETE FROM discipline WHERE id = ?");
    $del->bind_param("i", $del_id);
    if ($del->execute()) {
        $message = "<div class='alert success'>Discipline record deleted!</div>";
    }
    $del->close();
}

$edit_rec = null;
if (isset($_GET['edit_id'])) {
    $edit_id = intval($_GET['edit_id']);
    $e_stmt = $conn->prepare("SELECT discipline.*, students.full_name, students.reg_number FROM discipline JOIN students ON discipline.student_id = students.id WHERE discipline.id = ?");
    $e_stmt->bind_param("i", $edit_id);
    $e_stmt->execute();
    $edit_rec = $e_stmt->get_result()->fetch_assoc();
    $e_stmt->close();
}

$offense_count = $conn->query("SELECT COUNT(*) AS c FROM discipline WHERE record_type = 'Offense'")->fetch_assoc()['c'];
$positive_count = $conn->query("SELECT COUNT(*) AS c FROM discipline WHERE record_type = 'Positive'")->fetch_assoc()['c'];

$students_list = $conn->query("SELECT id, reg_number, full_name, class_level FROM students ORDER BY full_name ASC");
$records_result = $conn->query("
    SELECT discipline.*, students.reg_number, students.full_name, students.class_level 
    FROM discipline JOIN students ON discipline.student_id = students.id 
    ORDER BY discipline.record_date DESC, discipline.id DESC
");
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Discipline Master Portal | Secondary School SMS</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
        body { background-color: lightskyblue; padding: 20px; }
        .container { max-width: 1100px; margin: 0 auto; }
        .header-bar {
            background: #1e3c72; color: white; padding: 20px 25px; border-radius: 8px;
            display: flex; justify-content: space-between; align-items: center; margin-bottom: 25px; flex-wrap: wrap; gap: 10px;
        }
        .btn-logout { background: #dc3545; color: white; text-decoration: none; padding: 8px 15px; border-radius: 5px; font-weight: bold; font-size: 14px; }
        .cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 20px; margin-bottom: 25px; }
        .card { background: white; padding: 20px; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.06); border-left: 5px solid #dc3545; }
        .card h4 { color: #666; font-size: 14px; margin-bottom: 8px; }
        .card p { font-size: 26px; font-weight: bold; color: #1e3c72; }
        .alert { padding: 12px 15px; border-radius: 5px; margin-bottom: 20px; font-size: 14px; }
        .alert.success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .alert.error { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        .card-box { background: white; padding: 25px; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.06); margin-bottom: 25px; }
        .card-box h3 { color: #1e3c72; margin-bottom: 15px; border-bottom: 2px solid #f4f6f9; padding-bottom: 10px; }
        .form-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 15px; }
        .form-group label { display: block; margin-bottom: 5px; font-size: 13px; font-weight: 600; color: #333; }
        .form-group input, .form-group select { width: 100%; padding: 10px; border: 1px solid #ccc; border-radius: 5px; font-size: 14px; }
        .btn-submit {
            background: #28a745; color: white; border: none; padding: 11px 25px;
            border-radius: 5px; font-weight: bold; cursor: pointer; margin-top: 15px; font-size: 14px;
        }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        table th, table td { padding: 12px; text-align: left; border-bottom: 1px solid #eee; font-size: 13px; }
        table th { background: #1e3c72; color: white; }
        .badge { padding: 4px 10px; border-radius: 12px; font-size: 11px; font-weight: bold; color: white; }
        .type-Positive { background: #28a745; }
        .type-Offense { background: #dc3545; }
        .btn-edit { background: #007bff; color: white; padding: 4px 8px; text-decoration: none; border-radius: 4px; font-size: 11px; margin-right: 4px; }
        .btn-del { background: #dc3545; color: white; padding: 4px 8px; text-decoration: none; border-radius: 4px; font-size: 11px; }
    </style>
</head>
<body>

<div class="container">
    <div class="header-bar">
        <div>
            <h2>Discipline Master Portal</h2>
            <p>Welcome, <strong><?php echo htmlspecialchars($_SESSION['full_name']); ?></strong></p>
        </div>
        <div>
            <a href="change_password.php" style="background:#ffc107; color:#333; text-decoration:none; padding:8px 15px; border-radius:5px; font-weight:bold; font-size:14px; margin-right:8px;">Change Password</a>
            <a href="logout.php" class="btn-logout">Logout</a>
        </div>
    </div>

    <div class="cards">
        <div class="card">
            <h4>Disciplinary Offenses</h4>
            <p style="color:#dc3545;"><?php echo $offense_count; ?></p>
        </div>
        <div class="card" style="border-left-color: #28a745;">
            <h4>Commendations & Good Conduct</h4>
            <p style="color:#28a745;"><?php echo $positive_count; ?></p>
        </div>
    </div>

    <?php echo $message; ?>

    <div class="card-box" style="<?php echo $edit_rec ? 'border: 2px solid #007bff;' : ''; ?>">
        <h3 style="<?php echo $edit_rec ? 'color:#007bff;' : ''; ?>">
            <?php echo $edit_rec ? 'Edit Discipline Record: ' . htmlspecialchars($edit_rec['full_name']) : '+ Record Student Conduct / Discipline'; ?>
        </h3>
        <form method="POST" action="discipline_dashboard.php">
            <?php if ($edit_rec): ?>
                <input type="hidden" name="record_id" value="<?php echo $edit_rec['id']; ?>">
            <?php endif; ?>
            <div class="form-grid">
                <div class="form-group">
                    <label>Student</label>
                    <?php if ($edit_rec): ?>
                        <input type="text" value="<?php echo htmlspecialchars($edit_rec['reg_number'] . " - " . $edit_rec['full_name']); ?>" readonly style="background:#eee;">
                    <?php else: ?>
                        <select name="student_id" required>
                            <option value="">-- Select Student --</option>
                            <?php while ($st = $students_list->fetch_assoc()): ?>
                                <option value="<?php echo $st['id']; ?>">
                                    <?php echo htmlspecialchars($st['reg_number'] . " - " . $st['full_name'] . " (" . $st['class_level'] . ")"); ?>
                                </option>
                            <?php endwhile; ?>
                        </select>
                    <?php endif; ?>
                </div>
                <div class="form-group">
                    <label>Record Type</label>
                    <select name="record_type" required>
                        <option value="Offense" <?php echo ($edit_rec && $edit_rec['record_type'] === 'Offense') ? 'selected' : ''; ?>>Disciplinary Offense</option>
                        <option value="Positive" <?php echo ($edit_rec && $edit_rec['record_type'] === 'Positive') ? 'selected' : ''; ?>>Good Conduct / Commendation</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Date</label>
                    <input type="date" name="record_date" value="<?php echo $edit_rec ? $edit_rec['record_date'] : date('Y-m-d'); ?>" required>
                </div>
                <div class="form-group" style="grid-column: span 2;">
                    <label>Incident / Conduct Description</label>
                    <input type="text" name="description" value="<?php echo $edit_rec ? htmlspecialchars($edit_rec['description']) : ''; ?>" placeholder="e.g., Late arrival to school without permission" required>
                </div>
                <div class="form-group">
                    <label>Action Taken / Award</label>
                    <input type="text" name="action_taken" value="<?php echo $edit_rec ? htmlspecialchars($edit_rec['action_taken']) : ''; ?>" placeholder="e.g., Written warning & campus cleaning" required>
                </div>
            </div>
            <?php if ($edit_rec): ?>
                <button type="submit" name="update_record" class="btn-submit" style="background:#007bff;">Update Record</button>
                <a href="discipline_dashboard.php" style="margin-left:15px; color:#dc3545; font-size:14px;">Cancel</a>
            <?php else: ?>
                <button type="submit" name="add_record" class="btn-submit">+ Save Record</button>
            <?php endif; ?>
        </form>
    </div>

    <div class="card-box">
        <h3>School Disciplinary Records</h3>
        <table>
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Student</th>
                    <th>Class</th>
                    <th>Type</th>
                    <th>Description</th>
                    <th>Action Taken</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($records_result->num_rows > 0): ?>
                    <?php while ($r = $records_result->fetch_assoc()): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($r['record_date']); ?></td>
                            <td><strong><?php echo htmlspecialchars($r['full_name'] . " (" . $r['reg_number'] . ")"); ?></strong></td>
                            <td><?php echo htmlspecialchars($r['class_level']); ?></td>
                            <td>
                                <?php if ($r['record_type'] === 'Positive'): ?>
                                    <span class="badge type-Positive">Good Conduct</span>
                                <?php else: ?>
                                    <span class="badge type-Offense">Offense</span>
                                <?php endif; ?>
                            </td>
                            <td><?php echo htmlspecialchars($r['description']); ?></td>
                            <td><?php echo htmlspecialchars($r['action_taken']); ?></td>
                            <td>
                                <a href="discipline_dashboard.php?edit_id=<?php echo $r['id']; ?>" class="btn-edit">Edit</a>
                                <a href="discipline_dashboard.php?delete_id=<?php echo $r['id']; ?>" class="btn-del" onclick="return confirm('Delete this record?');">Delete</a>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr><td colspan="7" style="text-align:center; color:#777;">No disciplinary records found.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

</body>
</html>

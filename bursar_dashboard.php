<?php
session_start();
require 'db.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'bursar') {
    header("Location: index.html");
    exit();
}

$message = "";

// 1. RECORD NEW FEE PAYMENT
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['record_fee'])) {
    $student_id = intval($_POST['student_id']);
    $receipt_no = trim($_POST['receipt_no']);
    $academic_year = trim($_POST['academic_year']);
    $total_fee = floatval($_POST['total_fee']);
    $amount_paid = floatval($_POST['amount_paid']);
    $payment_date = $_POST['payment_date'];

    if ($amount_paid < 0 || $total_fee <= 0) {
        $message = "<div class='alert error'>Please enter valid fee amounts!</div>";
    } elseif ($amount_paid > $total_fee) {
        $message = "<div class='alert error'>Amount paid cannot exceed total required fee!</div>";
    } else {
        $balance = $total_fee - $amount_paid;

        $check = $conn->prepare("SELECT id FROM fees WHERE receipt_no = ?");
        $check->bind_param("s", $receipt_no);
        $check->execute();
        $check->store_result();

        if ($check->num_rows > 0) {
            $message = "<div class='alert error'>Receipt number ($receipt_no) has already been used!</div>";
        } else {
            $stmt = $conn->prepare("INSERT INTO fees (student_id, receipt_no, academic_year, total_fee, amount_paid, balance, payment_date) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("issddds", $student_id, $receipt_no, $academic_year, $total_fee, $amount_paid, $balance, $payment_date);

            if ($stmt->execute()) {
                $message = "<div class='alert success'>Fee payment recorded! Remaining Balance: <strong>" . number_format($balance) . " TZS</strong></div>";
            } else {
                $message = "<div class='alert error'>Error: " . $conn->error . "</div>";
            }
            $stmt->close();
        }
        $check->close();
    }
}

// 2. COMPLETE BALANCE (PAY BALANCE)
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['complete_balance'])) {
    $fee_id = intval($_POST['fee_id']);
    $extra_payment = floatval($_POST['extra_payment']);
    $new_date = $_POST['new_payment_date'];

    $f_stmt = $conn->prepare("SELECT total_fee, amount_paid, balance FROM fees WHERE id = ?");
    $f_stmt->bind_param("i", $fee_id);
    $f_stmt->execute();
    $current_fee = $f_stmt->get_result()->fetch_assoc();
    $f_stmt->close();

    if ($current_fee) {
        if ($extra_payment <= 0 || $extra_payment > $current_fee['balance']) {
            $message = "<div class='alert error'>Installment amount must be greater than 0 and not exceed remaining balance (" . number_format($current_fee['balance']) . " TZS)!</div>";
        } else {
            $updated_paid = $current_fee['amount_paid'] + $extra_payment;
            $updated_balance = $current_fee['total_fee'] - $updated_paid;

            $upd_stmt = $conn->prepare("UPDATE fees SET amount_paid = ?, balance = ?, payment_date = ? WHERE id = ?");
            $upd_stmt->bind_param("ddsi", $updated_paid, $updated_balance, $new_date, $fee_id);

            if ($upd_stmt->execute()) {
                $message = "<div class='alert success'>Additional payment received! New Balance: <strong>" . number_format($updated_balance) . " TZS</strong></div>";
            }
            $upd_stmt->close();
        }
    }
}

$edit_fee = null;
if (isset($_GET['pay_balance_id'])) {
    $pay_id = intval($_GET['pay_balance_id']);
    $e_stmt = $conn->prepare("SELECT fees.*, students.full_name, students.reg_number FROM fees JOIN students ON fees.student_id = students.id WHERE fees.id = ?");
    $e_stmt->bind_param("i", $pay_id);
    $e_stmt->execute();
    $edit_fee = $e_stmt->get_result()->fetch_assoc();
    $e_stmt->close();
}

$stats = $conn->query("SELECT SUM(amount_paid) AS collected, SUM(balance) AS pending FROM fees")->fetch_assoc();
$total_collected = $stats['collected'] ?? 0;
$total_pending = $stats['pending'] ?? 0;

$students_list = $conn->query("SELECT id, reg_number, full_name, class_level FROM students ORDER BY full_name ASC");

$search = "";
if (isset($_GET['search']) && !empty(trim($_GET['search']))) {
    $search = trim($_GET['search']);
    $search_param = "%$search%";
    $sql = $conn->prepare("SELECT fees.*, students.reg_number, students.full_name, students.class_level 
                           FROM fees JOIN students ON fees.student_id = students.id 
                           WHERE students.full_name LIKE ? OR students.reg_number LIKE ? OR fees.receipt_no LIKE ? 
                           ORDER BY fees.id DESC");
    $sql->bind_param("sss", $search_param, $search_param, $search_param);
    $sql->execute();
    $fees_result = $sql->get_result();
} else {
    $fees_result = $conn->query("SELECT fees.*, students.reg_number, students.full_name, students.class_level 
                                 FROM fees JOIN students ON fees.student_id = students.id 
                                 ORDER BY fees.id DESC");
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bursar Portal | Secondary School SMS</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
        body { background-color: lightskyblue; padding: 20px; }
        .container { max-width: 1100px; margin: 0 auto; }
        .header-bar {
            background: #1e3c72; color: white; padding: 20px 25px; border-radius: 8px;
            display: flex; justify-content: space-between; align-items: center; margin-bottom: 25px; flex-wrap: wrap; gap: 10px;
        }
        .header-actions { display: flex; gap: 10px; }
        .btn-print { background: #28a745; color: white; border: none; padding: 8px 15px; border-radius: 5px; cursor: pointer; font-weight: bold; }
        .btn-logout { background: #dc3545; color: white; text-decoration: none; padding: 8px 15px; border-radius: 5px; font-weight: bold; font-size: 14px; }
        .summary-cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 20px; margin-bottom: 25px; }
        .s-card { background: white; padding: 20px; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.06); border-left: 5px solid #28a745; }
        .s-card h4 { color: #666; font-size: 14px; margin-bottom: 8px; }
        .s-card p { font-size: 24px; font-weight: bold; color: #1e3c72; }
        .alert { padding: 12px 15px; border-radius: 5px; margin-bottom: 20px; font-size: 14px; }
        .alert.success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .alert.error { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        .card-box { background: white; padding: 25px; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.06); margin-bottom: 25px; }
        .card-box h3 { color: #1e3c72; margin-bottom: 15px; border-bottom: 2px solid #f4f6f9; padding-bottom: 10px; }
        .form-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 15px; }
        .form-group label { display: block; margin-bottom: 5px; font-size: 13px; font-weight: 600; color: #333; }
        .form-group input, .form-group select { width: 100%; padding: 10px; border: 1px solid #ccc; border-radius: 5px; font-size: 14px; }
        .btn-submit { margin-top: 15px; padding: 10px 25px; background: #28a745; color: white; border: none; border-radius: 5px; font-weight: bold; cursor: pointer; }
        .table-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px; flex-wrap: wrap; gap: 10px; }
        .search-box input { padding: 8px 12px; border: 1px solid #ccc; border-radius: 5px; width: 250px; }
        .search-box button { padding: 8px 15px; background: #1e3c72; color: white; border: none; border-radius: 5px; cursor: pointer; }
        table { width: 100%; border-collapse: collapse; }
        table th, table td { padding: 12px; text-align: left; border-bottom: 1px solid #eee; font-size: 14px; }
        table th { background: #1e3c72; color: white; }
        .badge { padding: 4px 10px; border-radius: 12px; font-weight: bold; font-size: 12px; color: white; }
        .status-paid { background: #28a745; }
        .status-partial { background: #ffc107; color: #333; }
        .btn-pay-bal { background: #007bff; color: white; padding: 5px 10px; text-decoration: none; border-radius: 4px; font-size: 12px; font-weight: bold; }
        @media print {
            .header-actions, .no-print, .search-box { display: none; }
            body { background: white; padding: 0; }
            .card-box { box-shadow: none; border: 1px solid #ddd; }
        }
    </style>
</head>
<body>

<div class="container">
    <div class="header-bar">
        <div>
            <h2>Bursar Portal - Finance & Fee Management</h2>
            <p>Welcome, <strong><?php echo htmlspecialchars($_SESSION['full_name']); ?></strong></p>
        </div>
        <div class="header-actions">
            <button onclick="window.print()" class="btn-print">Print Statement</button>
            <a href="change_password.php" style="background:#ffc107; color:#333; text-decoration:none; padding:8px 15px; border-radius:5px; font-weight:bold; font-size:14px;">Change Password</a>
            <a href="logout.php" class="btn-logout">Logout</a>
        </div>
    </div>

    <div class="summary-cards">
        <div class="s-card">
            <h4>Total Fees Collected</h4>
            <p style="color:#28a745;"><?php echo number_format($total_collected); ?> TZS</p>
        </div>
        <div class="s-card" style="border-left-color: #dc3545;">
            <h4>Total Outstanding Balance</h4>
            <p style="color:#dc3545;"><?php echo number_format($total_pending); ?> TZS</p>
        </div>
    </div>

    <?php echo $message; ?>

    <?php if ($edit_fee): ?>
        <div class="card-box no-print" style="border: 2px solid #007bff;">
            <h3 style="color:#007bff;">Complete Balance for: <?php echo htmlspecialchars($edit_fee['full_name'] . " (" . $edit_fee['reg_number'] . ")"); ?></h3>
            <form method="POST" action="bursar_dashboard.php">
                <input type="hidden" name="fee_id" value="<?php echo $edit_fee['id']; ?>">
                <div class="form-grid">
                    <div class="form-group">
                        <label>Receipt No</label>
                        <input type="text" value="<?php echo htmlspecialchars($edit_fee['receipt_no']); ?>" readonly style="background:#eee;">
                    </div>
                    <div class="form-group">
                        <label>Remaining Balance (TZS)</label>
                        <input type="text" value="<?php echo number_format($edit_fee['balance']); ?> TZS" readonly style="background:#eee; color:#dc3545; font-weight:bold;">
                    </div>
                    <div class="form-group">
                        <label>Amount Paying Now (TZS)</label>
                        <input type="number" name="extra_payment" max="<?php echo $edit_fee['balance']; ?>" value="<?php echo $edit_fee['balance']; ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Payment Date</label>
                        <input type="date" name="new_payment_date" value="<?php echo date('Y-m-d'); ?>" required>
                    </div>
                </div>
                <button type="submit" name="complete_balance" class="btn-submit" style="background:#007bff;">Confirm Payment</button>
                <a href="bursar_dashboard.php" style="margin-left:15px; color:#dc3545; font-size:14px;">Cancel</a>
            </form>
        </div>
    <?php endif; ?>

    <div class="card-box no-print">
        <h3>Record New Fee Payment</h3>
        <form method="POST" action="">
            <div class="form-grid">
                <div class="form-group">
                    <label>Select Student</label>
                    <select name="student_id" required>
                        <option value="">-- Select Student --</option>
                        <?php while ($st = $students_list->fetch_assoc()): ?>
                            <option value="<?php echo $st['id']; ?>">
                                <?php echo htmlspecialchars($st['reg_number'] . " - " . $st['full_name'] . " (" . $st['class_level'] . ")"); ?>
                            </option>
                        <?php endwhile; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Receipt Number</label>
                    <input type="text" name="receipt_no" placeholder="e.g., REC/2026/002" required>
                </div>
                <div class="form-group">
                    <label>Academic Year</label>
                    <select name="academic_year" required>
                        <option value="2026">2026</option>
                        <option value="2027">2027</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Total Required Fee (TZS)</label>
                    <input type="number" name="total_fee" placeholder="e.g., 500000" required>
                </div>
                <div class="form-group">
                    <label>Amount Paid (TZS)</label>
                    <input type="number" name="amount_paid" placeholder="e.g., 500000" required>
                </div>
                <div class="form-group">
                    <label>Payment Date</label>
                    <input type="date" name="payment_date" value="<?php echo date('Y-m-d'); ?>" required>
                </div>
            </div>
            <button type="submit" name="record_fee" class="btn-submit">+ Save Payment</button>
        </form>
    </div>

    <div class="card-box">
        <div class="table-header">
            <h3>Fee Payment Financial Statement</h3>
            <form method="GET" action="" class="search-box">
                <input type="text" name="search" placeholder="Search name, reg no, or receipt..." value="<?php echo htmlspecialchars($search); ?>">
                <button type="submit">Search</button>
                <?php if($search !== ""): ?>
                    <a href="bursar_dashboard.php" style="margin-left:5px; font-size:13px; color:#dc3545;">Clear</a>
                <?php endif; ?>
            </form>
        </div>

        <table>
            <thead>
                <tr>
                    <th>#</th>
                    <th>Receipt No</th>
                    <th>Student</th>
                    <th>Class</th>
                    <th>Total Fee</th>
                    <th>Paid (TZS)</th>
                    <th>Balance</th>
                    <th>Status</th>
                    <th>Date</th>
                    <th class="no-print">Action</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($fees_result->num_rows > 0): ?>
                    <?php $sn = 1; while ($row = $fees_result->fetch_assoc()): ?>
                        <tr>
                            <td><?php echo $sn++; ?></td>
                            <td><strong><?php echo htmlspecialchars($row['receipt_no']); ?></strong></td>
                            <td><?php echo htmlspecialchars($row['full_name'] . " (" . $row['reg_number'] . ")"); ?></td>
                            <td><?php echo htmlspecialchars($row['class_level']); ?></td>
                            <td><?php echo number_format($row['total_fee']); ?></td>
                            <td style="color:#28a745; font-weight:bold;"><?php echo number_format($row['amount_paid']); ?></td>
                            <td style="color:#dc3545; font-weight:bold;"><?php echo number_format($row['balance']); ?></td>
                            <td>
                                <?php if ($row['balance'] == 0): ?>
                                    <span class="badge status-paid">Paid</span>
                                <?php else: ?>
                                    <span class="badge status-partial">Partial</span>
                                <?php endif; ?>
                            </td>
                            <td><?php echo htmlspecialchars($row['payment_date']); ?></td>
                            <td class="no-print">
                                <?php if ($row['balance'] > 0): ?>
                                    <a href="bursar_dashboard.php?pay_balance_id=<?php echo $row['id']; ?>" class="btn-pay-bal">+ Pay Balance</a>
                                <?php else: ?>
                                    <span style="color:#28a745; font-size:12px;">Cleared</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr><td colspan="10" style="text-align:center; color:#777;">No fee payments recorded yet.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

</body>
</html>

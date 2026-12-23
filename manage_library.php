<?php
session_start();
require 'db.php';

if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['admin', 'academic', 'teacher'])) {
    header("Location: index.html");
    exit();
}

$role = $_SESSION['role'];
$message = "";

// 1. ADD NEW BOOK TO LIBRARY
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['add_book'])) {
    $book_code = trim($_POST['book_code']);
    $title = trim($_POST['title']);
    $author = trim($_POST['author']);
    $subject = trim($_POST['subject']);
    $copies = intval($_POST['total_copies']);

    if ($copies <= 0) {
        $message = "<div class='alert error'>Total copies must be at least 1!</div>";
    } else {
        $check = $conn->prepare("SELECT id FROM books WHERE book_code = ?");
        $check->bind_param("s", $book_code);
        $check->execute();
        $check->store_result();

        if ($check->num_rows > 0) {
            $message = "<div class='alert error'>Book code ($book_code) already exists!</div>";
        } else {
            $stmt = $conn->prepare("INSERT INTO books (book_code, title, author, subject, total_copies, available_copies) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("ssssii", $book_code, $title, $author, $subject, $copies, $copies);
            if ($stmt->execute()) {
                $message = "<div class='alert success'>Book <strong>$title</strong> added to the library!</div>";
            } else {
                $message = "<div class='alert error'>Error: " . $conn->error . "</div>";
            }
            $stmt->close();
        }
        $check->close();
    }
}

// 2. ISSUE BOOK TO STUDENT
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['issue_book'])) {
    $book_id = intval($_POST['book_id']);
    $student_id = intval($_POST['student_id']);
    $issue_date = $_POST['issue_date'];
    $due_date = $_POST['due_date'];

    $b_check = $conn->prepare("SELECT title, available_copies FROM books WHERE id = ?");
    $b_check->bind_param("i", $book_id);
    $b_check->execute();
    $book_data = $b_check->get_result()->fetch_assoc();
    $b_check->close();

    if ($book_data && $book_data['available_copies'] > 0) {
        $iss = $conn->prepare("INSERT INTO book_issues (book_id, student_id, issue_date, due_date, status) VALUES (?, ?, ?, ?, 'Issued')");
        $iss->bind_param("iiss", $book_id, $student_id, $issue_date, $due_date);

        if ($iss->execute()) {
            $conn->query("UPDATE books SET available_copies = available_copies - 1 WHERE id = $book_id");
            $message = "<div class='alert success'>Book issued to student successfully!</div>";
        }
        $iss->close();
    } else {
        $message = "<div class='alert error'>Sorry, no copies of this book are currently available!</div>";
    }
}

// 3. RETURN BOOK
if (isset($_GET['return_id'])) {
    $issue_id = intval($_GET['return_id']);
    $today = date('Y-m-d');

    $q = $conn->prepare("SELECT book_id, status FROM book_issues WHERE id = ?");
    $q->bind_param("i", $issue_id);
    $q->execute();
    $issue_row = $q->get_result()->fetch_assoc();
    $q->close();

    if ($issue_row && $issue_row['status'] === 'Issued') {
        $b_id = $issue_row['book_id'];
        $upd = $conn->prepare("UPDATE book_issues SET status = 'Returned', return_date = ? WHERE id = ?");
        $upd->bind_param("si", $today, $issue_id);
        if ($upd->execute()) {
            $conn->query("UPDATE books SET available_copies = available_copies + 1 WHERE id = $b_id");
            $message = "<div class='alert success'>Book returned and library inventory updated!</div>";
        }
        $upd->close();
    }
}

$books_result = $conn->query("SELECT * FROM books ORDER BY id DESC");
$available_books = $conn->query("SELECT id, book_code, title, available_copies FROM books WHERE available_copies > 0 ORDER BY title ASC");
$students_list = $conn->query("SELECT id, reg_number, full_name, class_level FROM students ORDER BY full_name ASC");
$issues_result = $conn->query("
    SELECT book_issues.*, books.book_code, books.title, students.reg_number, students.full_name, students.class_level 
    FROM book_issues 
    JOIN books ON book_issues.book_id = books.id 
    JOIN students ON book_issues.student_id = students.id 
    ORDER BY book_issues.status ASC, book_issues.id DESC
");

$back_link = "admin_dashboard.php";
if ($role === 'academic') $back_link = "academic_dashboard.php";
if ($role === 'teacher') $back_link = "teacher_dashboard.php";
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Library Management | Secondary School SMS</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
        body { background-color: lightskyblue; padding: 20px; }
        .container { max-width: 1150px; margin: 0 auto; }
        .header-bar {
            background: #1e3c72; color: white; padding: 20px 25px; border-radius: 8px;
            display: flex; justify-content: space-between; align-items: center; margin-bottom: 25px;
        }
        .btn-back { background: #17a2b8; color: white; text-decoration: none; padding: 8px 15px; border-radius: 5px; font-weight: bold; font-size: 14px; }
        .alert { padding: 12px 15px; border-radius: 5px; margin-bottom: 20px; font-size: 14px; }
        .alert.success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .alert.error { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        .two-cols { display: grid; grid-template-columns: repeat(auto-fit, minmax(480px, 1fr)); gap: 20px; margin-bottom: 25px; }
        .card-box { background: white; padding: 25px; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.06); margin-bottom: 25px; }
        .card-box h3 { color: #1e3c72; margin-bottom: 15px; border-bottom: 2px solid #f4f6f9; padding-bottom: 10px; }
        .form-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 15px; }
        .form-group label { display: block; margin-bottom: 5px; font-size: 13px; font-weight: 600; }
        .form-group input, .form-group select { width: 100%; padding: 10px; border: 1px solid #ccc; border-radius: 5px; font-size: 14px; }
        .btn-green { background: #28a745; color: white; border: none; padding: 10px 20px; border-radius: 5px; cursor: pointer; font-weight: bold; margin-top: 15px; }
        .btn-blue { background: #007bff; color: white; border: none; padding: 10px 20px; border-radius: 5px; cursor: pointer; font-weight: bold; margin-top: 15px; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        table th, table td { padding: 11px; text-align: left; border-bottom: 1px solid #eee; font-size: 13px; }
        table th { background: #1e3c72; color: white; }
        .badge { padding: 4px 10px; border-radius: 12px; font-size: 11px; font-weight: bold; color: white; }
        .st-Issued { background: #ffc107; color: #333; }
        .st-Returned { background: #28a745; }
        .btn-return { background: #17a2b8; color: white; padding: 5px 10px; text-decoration: none; border-radius: 4px; font-size: 12px; font-weight: bold; }
    </style>
</head>
<body>

<div class="container">
    <div class="header-bar">
        <div>
            <h2>School Library Management</h2>
            <p>Register books, issue to students, and track returns</p>
        </div>
        <a href="<?php echo $back_link; ?>" class="btn-back">&larr; Back to Dashboard</a>
    </div>

    <?php echo $message; ?>

    <div class="two-cols">
        <div class="card-box" style="margin-bottom:0;">
            <h3>+ Add New Book to Library</h3>
            <form method="POST">
                <div class="form-grid">
                    <div class="form-group">
                        <label>Book Code</label>
                        <input type="text" name="book_code" placeholder="e.g., TIE/F2/MATH" required>
                    </div>
                    <div class="form-group">
                        <label>Book Title</label>
                        <input type="text" name="title" placeholder="e.g., Basic Mathematics Form 2" required>
                    </div>
                    <div class="form-group">
                        <label>Author / Publisher</label>
                        <input type="text" name="author" placeholder="e.g., TIE" required>
                    </div>
                    <div class="form-group">
                        <label>Subject</label>
                        <input type="text" name="subject" placeholder="e.g., Mathematics" required>
                    </div>
                    <div class="form-group">
                        <label>Total Copies</label>
                        <input type="number" name="total_copies" min="1" value="10" required>
                    </div>
                </div>
                <button type="submit" name="add_book" class="btn-green">+ Save Book</button>
            </form>
        </div>

        <div class="card-box" style="margin-bottom:0;">
            <h3 style="color:#007bff;">Issue Book to Student</h3>
            <form method="POST">
                <div class="form-grid">
                    <div class="form-group">
                        <label>Select Available Book</label>
                        <select name="book_id" required>
                            <option value="">-- Select Book --</option>
                            <?php while ($bk = $available_books->fetch_assoc()): ?>
                                <option value="<?php echo $bk['id']; ?>">
                                    <?php echo htmlspecialchars($bk['book_code'] . " - " . $bk['title'] . " (Available: " . $bk['available_copies'] . ")"); ?>
                                </option>
                            <?php endwhile; ?>
                        </select>
                    </div>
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
                        <label>Issue Date</label>
                        <input type="date" name="issue_date" value="<?php echo date('Y-m-d'); ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Due Date</label>
                        <input type="date" name="due_date" value="<?php echo date('Y-m-d', strtotime('+14 days')); ?>" required>
                    </div>
                </div>
                <button type="submit" name="issue_book" class="btn-blue">Issue Book</button>
            </form>
        </div>
    </div>

    <div class="card-box">
        <h3>Issued Books History</h3>
        <table>
            <thead>
                <tr>
                    <th>#</th>
                    <th>Book</th>
                    <th>Student</th>
                    <th>Class</th>
                    <th>Issue Date</th>
                    <th>Due Date</th>
                    <th>Status</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($issues_result->num_rows > 0): ?>
                    <?php $sn = 1; while ($iss = $issues_result->fetch_assoc()): ?>
                        <tr>
                            <td><?php echo $sn++; ?></td>
                            <td><strong><?php echo htmlspecialchars($iss['title'] . " (" . $iss['book_code'] . ")"); ?></strong></td>
                            <td><?php echo htmlspecialchars($iss['full_name'] . " (" . $iss['reg_number'] . ")"); ?></td>
                            <td><?php echo htmlspecialchars($iss['class_level']); ?></td>
                            <td><?php echo htmlspecialchars($iss['issue_date']); ?></td>
                            <td><?php echo htmlspecialchars($iss['due_date']); ?></td>
                            <td><span class="badge st-<?php echo $iss['status']; ?>"><?php echo $iss['status']; ?></span></td>
                            <td>
                                <?php if ($iss['status'] === 'Issued'): ?>
                                    <a href="manage_library.php?return_id=<?php echo $iss['id']; ?>" class="btn-return" onclick="return confirm('Confirm student has returned this book?');">Return Book</a>
                                <?php else: ?>
                                    <span style="color:#28a745; font-size:12px;">Returned (<?php echo $iss['return_date']; ?>)</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr><td colspan="8" style="text-align:center; color:#777;">No books issued yet.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <div class="card-box">
        <h3>Library Books Inventory</h3>
        <input type="text" id="bookSearch" onkeyup="filterBooks()" placeholder="Search book title, subject, or form (e.g., Form 2 or Computer)..." style="width:100%; max-width:450px; padding:10px; margin-bottom:15px; border:1px solid #ccc; border-radius:5px; font-size:14px;">
        <table id="booksTable">
            <thead>
                <tr>
                    <th>Code</th>
                    <th>Book Title</th>
                    <th>Author</th>
                    <th>Subject</th>
                    <th>Total Copies</th>
                    <th>Available Copies</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($books_result->num_rows > 0): ?>
                    <?php while ($b = $books_result->fetch_assoc()): ?>
                        <tr>
                            <td><strong><?php echo htmlspecialchars($b['book_code']); ?></strong></td>
                            <td><?php echo htmlspecialchars($b['title']); ?></td>
                            <td><?php echo htmlspecialchars($b['author']); ?></td>
                            <td><?php echo htmlspecialchars($b['subject']); ?></td>
                            <td><?php echo $b['total_copies']; ?></td>
                            <td style="color:#28a745; font-weight:bold;"><?php echo $b['available_copies']; ?></td>
                        </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr><td colspan="6" style="text-align:center; color:#777;">No books registered in the library yet.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
function filterBooks() {
    let input = document.getElementById("bookSearch").value.toLowerCase();
    let rows = document.querySelectorAll("#booksTable tbody tr");
    rows.forEach(row => {
        let text = row.textContent.toLowerCase();
        row.style.display = text.includes(input) ? "" : "none";
    });
}
</script>

</body>
</html>

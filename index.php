<?php
require_once 'db.php';
require_once 'auth.php';

$page = $_GET['page'] ?? 'dashboard';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (($_POST['action'] ?? '') === 'login') {
        verifyCsrf();

        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';

        $stmt = $conn->prepare(
            "SELECT u.*, f.full_name FROM users u
             LEFT JOIN faculty f ON f.id=u.faculty_id
             WHERE u.username=? LIMIT 1"
        );
        $stmt->bind_param("s", $username);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();

        if ($user && password_verify($password, $user['password'])) {
            session_regenerate_id(true);
            $_SESSION['user'] = [
                'id' => (int)$user['id'],
                'username' => $user['username'],
                'role' => $user['role'],
                'faculty_id' => $user['faculty_id'],
                'name' => $user['full_name'] ?: $user['username']
            ];
            logAction($conn, 'Login', 'Successful login');
            header('Location: index.php');
            exit;
        }

        $error = 'Invalid username or password.';
        $page = 'login';
    } elseif (($_POST['action'] ?? '') === 'logout') {
        verifyCsrf();
        $_SESSION = [];
        session_destroy();
        header('Location: index.php?page=login');
        exit;
    } else {
        requireLogin();
        verifyCsrf();

        $action = $_POST['action'] ?? '';
        $role = $_SESSION['user']['role'];

        try {
            if ($role === 'admin') {
                switch ($action) {
                    case 'save_faculty':
                        $id = (int)($_POST['id'] ?? 0);
                        $fid = trim($_POST['faculty_id'] ?? '');
                        $name = trim($_POST['full_name'] ?? '');
                        $email = trim($_POST['email'] ?? '');
                        $dept = (int)($_POST['department_id'] ?? 0);
                        $type = $_POST['employment_type'] ?? 'Full-time';
                        $spec = trim($_POST['specialization'] ?? '');
                        $status = $_POST['status'] ?? 'Active';

                        if ($fid === '' || $name === '') {
                            throw new Exception('Faculty ID and name are required.');
                        }
                        if (!in_array($type, ['Full-time','Part-time'], true) ||
                            !in_array($status, ['Active','Inactive'], true)) {
                            throw new Exception('Invalid faculty settings.');
                        }

                        if ($id) {
                            $stmt = $conn->prepare(
                                "UPDATE faculty SET faculty_id=?,full_name=?,email=?,
                                 department_id=NULLIF(?,0),employment_type=?,
                                 specialization=?,status=? WHERE id=?"
                            );
                            $stmt->bind_param(
                                "sssisssi", $fid,$name,$email,$dept,$type,$spec,$status,$id
                            );
                        } else {
                            $stmt = $conn->prepare(
                                "INSERT INTO faculty
                                (faculty_id,full_name,email,department_id,
                                 employment_type,specialization,status)
                                VALUES (?,?,?,NULLIF(?,0),?,?,?)"
                            );
                            $stmt->bind_param(
                                "sssisss", $fid,$name,$email,$dept,$type,$spec,$status
                            );
                        }
                        $stmt->execute();
                        logAction($conn, 'Save faculty', $fid);
                        flash('Faculty record saved.');
                        break;

                    case 'delete_faculty':
                        $id = (int)$_POST['id'];
                        $stmt = $conn->prepare("DELETE FROM faculty WHERE id=?");
                        $stmt->bind_param("i", $id);
                        $stmt->execute();
                        flash('Faculty record deleted.');
                        break;

                    case 'delete_department':
                        $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
                        if (!$id || $id < 1) throw new Exception('Invalid department ID.');
                        $stmt = $conn->prepare("SELECT COUNT(*) n FROM faculty WHERE department_id=?");
                        $stmt->bind_param("i", $id); $stmt->execute();
                        $facultyCount = (int)$stmt->get_result()->fetch_assoc()['n'];
                        $stmt = $conn->prepare("SELECT COUNT(*) n FROM subjects WHERE department_id=?");
                        $stmt->bind_param("i", $id); $stmt->execute();
                        $subjectCount = (int)$stmt->get_result()->fetch_assoc()['n'];
                        if ($facultyCount || $subjectCount) throw new Exception('Cannot delete this department while faculty or subjects are assigned to it.');
                        $stmt = $conn->prepare("DELETE FROM departments WHERE id=?");
                        $stmt->bind_param("i", $id); $stmt->execute();
                        if (!$stmt->affected_rows) throw new Exception('Department not found.');
                        logAction($conn, 'Delete department', "Department ID: $id");
                        flash('Department deleted.');
                        break;

                    case 'delete_subject':
                        $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
                        if (!$id || $id < 1) throw new Exception('Invalid subject ID.');
                        $stmt = $conn->prepare("SELECT COUNT(*) n FROM teaching_assignments WHERE subject_id=?");
                        $stmt->bind_param("i", $id); $stmt->execute();
                        if ((int)$stmt->get_result()->fetch_assoc()['n'] > 0) throw new Exception('Cannot delete this subject while teaching assignments reference it.');
                        $stmt = $conn->prepare("DELETE FROM subjects WHERE id=?");
                        $stmt->bind_param("i", $id); $stmt->execute();
                        if (!$stmt->affected_rows) throw new Exception('Subject not found.');
                        logAction($conn, 'Delete subject', "Subject ID: $id");
                        flash('Subject deleted.');
                        break;

                    case 'delete_section':
                        $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
                        if (!$id || $id < 1) throw new Exception('Invalid section ID.');
                        $stmt = $conn->prepare("SELECT COUNT(*) n FROM teaching_assignments WHERE section_id=?");
                        $stmt->bind_param("i", $id); $stmt->execute();
                        if ((int)$stmt->get_result()->fetch_assoc()['n'] > 0) throw new Exception('Cannot delete this section while teaching assignments reference it.');
                        $stmt = $conn->prepare("DELETE FROM sections WHERE id=?");
                        $stmt->bind_param("i", $id); $stmt->execute();
                        if (!$stmt->affected_rows) throw new Exception('Section not found.');
                        logAction($conn, 'Delete section', "Section ID: $id");
                        flash('Section deleted.');
                        break;

                    case 'delete_room':
                        $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
                        if (!$id || $id < 1) throw new Exception('Invalid classroom ID.');
                        $stmt = $conn->prepare("SELECT COUNT(*) n FROM class_schedules WHERE classroom_id=?");
                        $stmt->bind_param("i", $id); $stmt->execute();
                        if ((int)$stmt->get_result()->fetch_assoc()['n'] > 0) throw new Exception('Cannot delete this classroom while class schedules reference it.');
                        $stmt = $conn->prepare("DELETE FROM classrooms WHERE id=?");
                        $stmt->bind_param("i", $id); $stmt->execute();
                        if (!$stmt->affected_rows) throw new Exception('Classroom not found.');
                        logAction($conn, 'Delete classroom', "Classroom ID: $id");
                        flash('Classroom deleted.');
                        break;

                    case 'save_department':
                        $id = (int)($_POST['id'] ?? 0);
                        $code = trim($_POST['code'] ?? '');
                        $name = trim($_POST['name'] ?? '');
                        $head = trim($_POST['department_head'] ?? '');
                        if ($code === '' || $name === '') {
                            throw new Exception('Department code and name are required.');
                        }

                        if ($id) {
                            $stmt = $conn->prepare(
                                "UPDATE departments SET code=?,name=?,department_head=? WHERE id=?"
                            );
                            $stmt->bind_param("sssi", $code,$name,$head,$id);
                        } else {
                            $stmt = $conn->prepare(
                                "INSERT INTO departments (code,name,department_head) VALUES (?,?,?)"
                            );
                            $stmt->bind_param("sss", $code,$name,$head);
                        }
                        $stmt->execute();
                        flash('Department saved.');
                        break;

                    case 'save_subject':
                        $id = (int)($_POST['id'] ?? 0);
                        $code = trim($_POST['code'] ?? '');
                        $name = trim($_POST['name'] ?? '');
                        $units = (float)($_POST['units'] ?? 3);
                        $lecture = (float)($_POST['lecture_hours'] ?? 0);
                        $lab = (float)($_POST['lab_hours'] ?? 0);
                        $dept = (int)($_POST['department_id'] ?? 0);

                        if ($code === '' || $name === '' || $units < 0 ||
                            $lecture < 0 || $lab < 0) {
                            throw new Exception('Enter valid subject information.');
                        }

                        if ($id) {
                            $stmt = $conn->prepare(
                                "UPDATE subjects SET code=?,name=?,units=?,
                                 lecture_hours=?,lab_hours=?,department_id=NULLIF(?,0)
                                 WHERE id=?"
                            );
                            $stmt->bind_param(
                                "ssdddii", $code,$name,$units,$lecture,$lab,$dept,$id
                            );
                        } else {
                            $stmt = $conn->prepare(
                                "INSERT INTO subjects
                                (code,name,units,lecture_hours,lab_hours,department_id)
                                VALUES (?,?,?,?,?,NULLIF(?,0))"
                            );
                            $stmt->bind_param(
                                "ssdddi", $code,$name,$units,$lecture,$lab,$dept
                            );
                        }
                        $stmt->execute();
                        flash('Subject saved.');
                        break;

                    case 'save_section':
                        $id = (int)($_POST['id'] ?? 0);
                        $name = trim($_POST['name'] ?? '');
                        $program = trim($_POST['program'] ?? '');
                        $year = trim($_POST['year_level'] ?? '');
                        $ay = trim($_POST['academic_year'] ?? '');
                        $semester = trim($_POST['semester'] ?? '');

                        if (!$name || !$program || !$year || !$ay || !$semester) {
                            throw new Exception('Complete all section fields.');
                        }

                        if ($id) {
                            $stmt = $conn->prepare(
                                "UPDATE sections SET name=?,program=?,year_level=?,
                                 academic_year=?,semester=? WHERE id=?"
                            );
                            $stmt->bind_param("sssssi",$name,$program,$year,$ay,$semester,$id);
                        } else {
                            $stmt = $conn->prepare(
                                "INSERT INTO sections
                                (name,program,year_level,academic_year,semester)
                                VALUES (?,?,?,?,?)"
                            );
                            $stmt->bind_param("sssss",$name,$program,$year,$ay,$semester);
                        }
                        $stmt->execute();
                        flash('Section saved.');
                        break;

                    case 'save_room':
                        $id = (int)($_POST['id'] ?? 0);
                        $room = trim($_POST['room_number'] ?? '');
                        $building = trim($_POST['building'] ?? '');
                        $type = $_POST['room_type'] ?? 'Lecture';
                        $capacity = (int)($_POST['capacity'] ?? 40);
                        $equipment = trim($_POST['equipment'] ?? '');
                        $status = $_POST['status'] ?? 'Available';

                        if (!$room || $capacity < 1 ||
                            !in_array($type,['Lecture','Laboratory','Other'],true) ||
                            !in_array($status,['Available','Unavailable'],true)) {
                            throw new Exception('Enter valid classroom information.');
                        }

                        if ($id) {
                            $stmt = $conn->prepare(
                                "UPDATE classrooms SET room_number=?,building=?,room_type=?,
                                 capacity=?,equipment=?,status=? WHERE id=?"
                            );
                            $stmt->bind_param(
                                "sssissi",$room,$building,$type,$capacity,$equipment,$status,$id
                            );
                        } else {
                            $stmt = $conn->prepare(
                                "INSERT INTO classrooms
                                (room_number,building,room_type,capacity,equipment,status)
                                VALUES (?,?,?,?,?,?)"
                            );
                            $stmt->bind_param(
                                "sssiss",$room,$building,$type,$capacity,$equipment,$status
                            );
                        }
                        $stmt->execute();
                        flash('Classroom saved.');
                        break;

                    case 'assign_workload':
                        $faculty = (int)($_POST['faculty_id'] ?? 0);
                        $subject = (int)($_POST['subject_id'] ?? 0);
                        $section = (int)($_POST['section_id'] ?? 0);
                        $ay = trim($_POST['academic_year'] ?? '');
                        $semester = trim($_POST['semester'] ?? '');

                        $stmt = $conn->prepare(
                            "SELECT COUNT(*) n FROM faculty WHERE id=? AND status='Active'"
                        );
                        $stmt->bind_param("i",$faculty);
                        $stmt->execute();
                        if (!$stmt->get_result()->fetch_assoc()['n']) {
                            throw new Exception('Select an active faculty member.');
                        }

                        $stmt = $conn->prepare(
                            "INSERT INTO teaching_assignments
                            (faculty_id,subject_id,section_id,academic_year,semester)
                            VALUES (?,?,?,?,?)"
                        );
                        $stmt->bind_param("iiiss",$faculty,$subject,$section,$ay,$semester);
                        $stmt->execute();
                        logAction($conn,'Assign workload',"Faculty ID: $faculty");
                        flash('Teaching assignment created.');
                        break;

                    case 'save_schedule':
                        $facultyId = (int)($_POST['faculty_id'] ?? 0);
                        $assignments = $_POST['assignment_id'] ?? [];
                        $rooms = $_POST['classroom_id'] ?? [];
                        $daysPosted = $_POST['day_of_week'] ?? [];
                        $starts = $_POST['start_time'] ?? [];
                        $ends = $_POST['end_time'] ?? [];
                        $daysAllowed = ['Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'];

                        if ($facultyId < 1 || !is_array($assignments) || !is_array($rooms) ||
                            !is_array($daysPosted) || !is_array($starts) || !is_array($ends)) {
                            throw new Exception('Select a faculty member and provide at least one schedule row.');
                        }

                        $rowCount = count($assignments);
                        if ($rowCount < 1 || $rowCount > 60 || count($rooms) !== $rowCount ||
                            count($daysPosted) !== $rowCount || count($starts) !== $rowCount || count($ends) !== $rowCount) {
                            throw new Exception('The weekly schedule rows are invalid. Please try again.');
                        }

                        $stmt = $conn->prepare("SELECT id FROM faculty WHERE id=? AND status='Active'");
                        $stmt->bind_param('i', $facultyId);
                        $stmt->execute();
                        if (!$stmt->get_result()->fetch_assoc()) throw new Exception('Select an active faculty member.');

                        $conn->begin_transaction();
                        $batch = [];
                        $batchKeys = [];
                        for ($i = 0; $i < $rowCount; $i++) {
                            $assignmentId = (int)$assignments[$i];
                            $roomId = (int)$rooms[$i];
                            $day = trim((string)$daysPosted[$i]);
                            $startTime = trim((string)$starts[$i]);
                            $endTime = trim((string)$ends[$i]);

                            if ($assignmentId < 1 || $roomId < 1 || !in_array($day, $daysAllowed, true) ||
                                !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $startTime) ||
                                !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $endTime) || $startTime >= $endTime) {
                                throw new Exception('Schedule row ' . ($i + 1) . ' has invalid assignment, room, day, or time.');
                            }

                            $stmt = $conn->prepare(
                                "SELECT a.id,a.faculty_id,a.section_id,a.academic_year,a.semester,
                                        s.code AS subject_code,s.name AS subject_name
                                 FROM teaching_assignments a
                                 JOIN subjects s ON s.id=a.subject_id
                                 WHERE a.id=? AND a.faculty_id=?"
                            );
                            $stmt->bind_param('ii', $assignmentId, $facultyId);
                            $stmt->execute();
                            $assignment = $stmt->get_result()->fetch_assoc();
                            if (!$assignment) throw new Exception('Schedule row ' . ($i + 1) . ' must use an assignment belonging to the selected faculty member.');

                            $stmt = $conn->prepare("SELECT id FROM classrooms WHERE id=? AND status='Available'");
                            $stmt->bind_param('i', $roomId);
                            $stmt->execute();
                            if (!$stmt->get_result()->fetch_assoc()) throw new Exception('Schedule row ' . ($i + 1) . ' uses a classroom that is not available.');

                            $stmt = $conn->prepare(
                                "SELECT cs.id FROM class_schedules cs
                                 JOIN teaching_assignments a ON a.id=cs.assignment_id
                                 WHERE cs.day_of_week=? AND cs.start_time < ? AND cs.end_time > ?
                                   AND a.academic_year=? AND a.semester=?
                                   AND (a.faculty_id=? OR a.section_id=? OR cs.classroom_id=?) LIMIT 1"
                            );
                            $stmt->bind_param('sssssiii', $day, $endTime, $startTime,
                                $assignment['academic_year'], $assignment['semester'],
                                $assignment['faculty_id'], $assignment['section_id'], $roomId);
                            $stmt->execute();
                            if ($stmt->get_result()->num_rows) {
                                throw new Exception('Schedule row ' . ($i + 1) . ' conflicts with an existing faculty, section, or classroom booking.');
                            }

                            foreach ($batch as $priorIndex => $prior) {
                                if ($prior['day'] !== $day || $prior['academic_year'] !== $assignment['academic_year'] ||
                                    $prior['semester'] !== $assignment['semester'] ||
                                    !($startTime < $prior['end'] && $endTime > $prior['start'])) continue;
                                if ($prior['faculty_id'] === (int)$assignment['faculty_id'] ||
                                    $prior['section_id'] === (int)$assignment['section_id'] ||
                                    $prior['room_id'] === $roomId) {
                                    throw new Exception('Schedule row ' . ($i + 1) . ' conflicts with schedule row ' . ($priorIndex + 1) . ' in this batch.');
                                }
                            }

                            $batch[] = [
                                'assignment_id' => $assignmentId,
                                'room_id' => $roomId,
                                'day' => $day,
                                'start' => $startTime,
                                'end' => $endTime,
                                'faculty_id' => (int)$assignment['faculty_id'],
                                'section_id' => (int)$assignment['section_id'],
                                'academic_year' => $assignment['academic_year'],
                                'semester' => $assignment['semester'],
                                'subject_code' => $assignment['subject_code']
                            ];
                        }

                        $insert = $conn->prepare(
                            "INSERT INTO class_schedules (assignment_id,classroom_id,day_of_week,start_time,end_time)
                             VALUES (?,?,?,?,?)"
                        );
                        foreach ($batch as $item) {
                            $insert->bind_param('iisss', $item['assignment_id'], $item['room_id'],
                                $item['day'], $item['start'], $item['end']);
                            $insert->execute();
                        }
                        $conn->commit();
                        logAction($conn, 'Create weekly schedule batch', count($batch) . ' schedule row(s) for faculty ID ' . $facultyId);
                        flash(count($batch) . ' schedule row(s) saved successfully.');
                        break;

                    case 'delete_schedule':
                        $id = (int)$_POST['id'];
                        $stmt = $conn->prepare("DELETE FROM class_schedules WHERE id=?");
                        $stmt->bind_param("i",$id);
                        $stmt->execute();
                        flash('Schedule deleted.');
                        break;

                    case 'request_decision':
                        $id = (int)($_POST['id'] ?? 0);
                        $status = $_POST['status'] ?? '';
                        $remarks = trim($_POST['remarks'] ?? '');

                        if (!in_array($status,['Approved','Rejected'],true)) {
                            throw new Exception('Invalid request status.');
                        }
                        $stmt = $conn->prepare(
                            "UPDATE schedule_requests SET status=?,remarks=? WHERE id=?"
                        );
                        $stmt->bind_param("ssi",$status,$remarks,$id);
                        $stmt->execute();
                        flash("Request $status.");
                        break;

                    case 'create_user':
                        $username = trim($_POST['username'] ?? '');
                        $password = $_POST['password'] ?? '';
                        $role = $_POST['role'] ?? '';
                        $fid = (int)($_POST['faculty_id'] ?? 0);

                        if (!preg_match('/^[A-Za-z0-9_.-]{3,50}$/',$username) ||
                            strlen($password) < 8 ||
                            !in_array($role,['admin','faculty'],true)) {
                            throw new Exception('Enter a valid username, password (8+ characters), and role.');
                        }

                        $hash = password_hash($password,PASSWORD_DEFAULT);
                        if ($role === 'faculty' && $fid > 0) {
                            $stmt = $conn->prepare(
                                "INSERT INTO users (username,password,role,faculty_id) VALUES (?,?,?,?)"
                            );
                            $stmt->bind_param("sssi",$username,$hash,$role,$fid);
                        } else {
                            $stmt = $conn->prepare(
                                "INSERT INTO users (username,password,role) VALUES (?,?,?)"
                            );
                            $stmt->bind_param("sss",$username,$hash,$role);
                        }
                        $stmt->execute();
                        flash('User account created.');
                        break;

                    default:
                        throw new Exception('Unknown action.');
                }
            } elseif ($role === 'faculty' && $action === 'submit_request') {
                $fid = (int)($_SESSION['user']['faculty_id'] ?? 0);
                $schedule = (int)($_POST['schedule_id'] ?? 0);
                $day = $_POST['requested_day'] ?? '';
                $start = $_POST['requested_start'] ?? '';
                $end = $_POST['requested_end'] ?? '';
                $reason = trim($_POST['reason'] ?? '');

                $days = ['Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'];
                if (!$fid || !in_array($day,$days,true) ||
                    !preg_match('/^\d{2}:\d{2}$/',$start) ||
                    !preg_match('/^\d{2}:\d{2}$/',$end) ||
                    $start >= $end || !$reason) {
                    throw new Exception('Complete the request form correctly.');
                }

                if ($schedule) {
                    $stmt = $conn->prepare(
                        "SELECT cs.id FROM class_schedules cs
                         JOIN teaching_assignments a ON a.id=cs.assignment_id
                         WHERE cs.id=? AND a.faculty_id=?"
                    );
                    $stmt->bind_param("ii",$schedule,$fid);
                    $stmt->execute();
                    if (!$stmt->get_result()->num_rows) {
                        throw new Exception('That schedule does not belong to you.');
                    }
                }

                $stmt = $conn->prepare(
                    "INSERT INTO schedule_requests
                    (faculty_id,schedule_id,requested_day,requested_start,
                     requested_end,reason) VALUES (?,NULLIF(?,0),?,?,?,?)"
                );
                $stmt->bind_param("iissss",$fid,$schedule,$day,$start,$end,$reason);
                $stmt->execute();
                flash('Schedule-change request submitted.');
            } else {
                throw new Exception('You do not have permission to perform this action.');
            }
        } catch (Throwable $ex) {
            if ($conn instanceof mysqli && ($conn->server_status & MYSQLI_SERVER_STATUS_IN_TRANS)) {
                $conn->rollback();
            }
            flash($ex instanceof mysqli_sql_exception
                ? 'Unable to save. Check for duplicate values or records in use.'
                : $ex->getMessage(), 'error');
        }

        header('Location: index.php?page=' . urlencode($_POST['return_page'] ?? 'dashboard'));
        exit;
    }
}

if ($page === 'logout') {
    if (!empty($_SESSION['user'])) {
        $_SESSION = [];
        session_destroy();
    }
    header('Location: index.php?page=login');
    exit;
}

if (empty($_SESSION['user'])) $page = 'login';
$user = $_SESSION['user'] ?? null;

if ($user && $user['role'] === 'faculty' &&
    in_array($page,['faculty','departments','subjects','sections','rooms',
    'workload','scheduling','users','reports','requests'],true)) {
    $page = 'dashboard';
}

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

function rows($conn, $sql) {
    return $conn->query($sql)->fetch_all(MYSQLI_ASSOC);
}

function countRows($conn, $table) {
    $allowed = ['faculty','subjects','sections','class_schedules',
        'teaching_assignments','schedule_requests','departments','classrooms'];
    if (!in_array($table,$allowed,true)) return 0;
    return (int)$conn->query("SELECT COUNT(*) n FROM `$table`")->fetch_assoc()['n'];
}

function postForm($action, $page, $fields = '') {
    echo '<form method="post" class="inline-form" onsubmit="return confirmAction(this)">';
    echo '<input type="hidden" name="csrf" value="'.e(csrfToken()).'">';
    echo '<input type="hidden" name="action" value="'.e($action).'">';
    echo '<input type="hidden" name="return_page" value="'.e($page).'">';
    echo $fields;
    echo '</form>';
}

$navAdmin = [
    'dashboard'=>'Dashboard','faculty'=>'Faculty Management',
    'departments'=>'Departments','subjects'=>'Subjects','sections'=>'Sections',
    'rooms'=>'Classrooms','workload'=>'Faculty Workload',
    'scheduling'=>'Academic Scheduling','requests'=>'Schedule Change Requests',
    'reports'=>'Reports','users'=>'User Accounts'
];
$navFaculty = [
    'dashboard'=>'Dashboard','profile'=>'My Profile','workload'=>'My Workload',
    'schedule'=>'My Schedule','myrequests'=>'Schedule Change Requests'
];

if ($page !== 'login') requireLogin();
$nav = ($user['role'] ?? '') === 'admin' ? $navAdmin : $navFaculty;
if (!isset($nav[$page]) && $page !== 'login') $page = 'dashboard';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>LSC Faculty Workload & Scheduling</title>
<link rel="stylesheet" href="style.css">
<script defer src="script.js"></script>
</head>
<body>
<?php if ($page === 'login'): ?>
<div class="login-layout">
    <div class="login-art">
        <div class="brand-mark">LSC</div>
        <h1>Academic Management System</h1>
        <p>Faculty Workload & Academic Scheduling</p>
        <div class="art-shapes">✦</div>
    </div>
    <div class="login-panel">
        <div class="brand-mobile">LSC · Faculty Portal</div>
        <span class="eyebrow">WELCOME BACK</span>
        <h2>Sign in to your account</h2>
        <p class="muted">Enter your credentials to continue.</p>
        <?php if ($error): ?><div class="alert error"><?=e($error)?></div><?php endif; ?>
        <form method="post" class="stack-form">
            <input type="hidden" name="csrf" value="<?=e(csrfToken())?>">
            <input type="hidden" name="action" value="login">
            <label>Username<input name="username" required autocomplete="username"></label>
            <label>Password<div class="password-wrap">
                <input type="password" id="password" name="password" required autocomplete="current-password">
                <button type="button" class="show-password" onclick="togglePassword()">Show</button>
            </div></label>
            <button class="btn primary full" type="submit">Sign In <span>→</span></button>
        </form>
        <p class="login-foot">Lyceum of Southern Luzon College</p>
    </div>
</div>
<?php else: ?>
<div class="app-shell">
<aside class="sidebar" id="sidebar">
    <div class="brand">
        <div class="brand-mark small">LSC</div>
        <div><strong>LSC Academic</strong><small>Workload & Scheduling</small></div>
    </div>
    <div class="nav-label">MAIN MENU</div>
    <nav>
        <?php foreach ($nav as $key=>$label): ?>
        <a class="nav-link <?= $page===$key?'active':'' ?>"
           href="index.php?page=<?=e($key)?>">
            <span class="nav-icon"><?=e([
                'dashboard'=>'▦','faculty'=>'♙','departments'=>'▤','subjects'=>'▣',
                'sections'=>'▥','rooms'=>'⌂','workload'=>'☷','scheduling'=>'▦',
                'requests'=>'◷','reports'=>'▥','users'=>'♙','profile'=>'♙',
                'schedule'=>'▦','myrequests'=>'◷'
            ][$key] ?? '•')?></span><?=e($label)?>
        </a>
        <?php endforeach; ?>
    </nav>
    <div class="sidebar-bottom">
        <div class="user-mini"><div class="avatar"><?=e(strtoupper(substr($user['name'] ?? 'U',0,1)))?></div>
            <div><strong><?=e($user['name'] ?? 'User')?></strong>
                <small><?=e(ucfirst($user['role']))?></small></div>
        </div>

        <!-- UPDATED LOGOUT FORM: only this logout block was changed -->
        <form method="post" action="index.php" class="inline-form" style="margin:0;">
            <input type="hidden" name="csrf" value="<?=e(csrfToken())?>">
            <input type="hidden" name="action" value="logout">
            <input type="hidden" name="return_page" value="login">
            <button class="nav-link logout" type="submit" style="width:100%;cursor:pointer;">↪ &nbsp; Log out</button>
        </form>
    </div>
</aside>

<main class="main-area">
<header class="topbar">
    <button class="menu-toggle" onclick="toggleSidebar()" aria-label="Toggle navigation">☰</button>
    <div class="breadcrumbs">LSC <span>/</span> <?=e($nav[$page] ?? 'Dashboard')?></div>
    <div class="topbar-right"><span class="term-chip">AY 2026–2027</span>
        <div class="avatar"><?=e(strtoupper(substr($user['name'] ?? 'U',0,1)))?></div>
    </div>
</header>
<div class="content">
<?php if ($flash): ?>
<div class="alert <?=e($flash['type'])?>"><?=e($flash['message'])?></div>
<?php endif; ?>

<?php
switch ($page) {
case 'dashboard':
    if ($user['role'] === 'admin') {
        $stats = [
            ['Total Faculty',countRows($conn,'faculty'),'♙'],
            ['Total Subjects',countRows($conn,'subjects'),'▣'],
            ['Total Sections',countRows($conn,'sections'),'▤'],
            ['Class Schedules',countRows($conn,'class_schedules'),'▦'],
            ['Pending Workloads',(int)$conn->query("SELECT COUNT(*) n FROM teaching_assignments WHERE status='Pending'")->fetch_assoc()['n'],'◷'],
            ['Pending Requests',(int)$conn->query("SELECT COUNT(*) n FROM schedule_requests WHERE status='Pending'")->fetch_assoc()['n'],'!']
        ];
    } else {
        $fid = (int)($user['faculty_id'] ?? 0);
        $stmt = $conn->prepare("SELECT COUNT(*) n FROM teaching_assignments WHERE faculty_id=?");
        $stmt->bind_param("i",$fid); $stmt->execute();
        $assigned = (int)$stmt->get_result()->fetch_assoc()['n'];
        $stmt = $conn->prepare(
            "SELECT COALESCE(SUM(s.lecture_hours+s.lab_hours),0) total
             FROM teaching_assignments a JOIN subjects s ON s.id=a.subject_id
             WHERE a.faculty_id=?"
        );
        $stmt->bind_param("i",$fid); $stmt->execute();
        $hours = $stmt->get_result()->fetch_assoc()['total'];
        $stmt = $conn->prepare("SELECT COUNT(*) n FROM schedule_requests WHERE faculty_id=? AND status='Pending'");
        $stmt->bind_param("i",$fid); $stmt->execute();
        $pending = $stmt->get_result()->fetch_assoc()['n'];
        $stats = [
            ['My Teaching Hours',$hours,'◷'],
            ['My Subjects',$assigned,'▣'],
            ['My Sections',$assigned,'▤'],
            ['Pending Requests',$pending,'◷']
        ];
    }
?>
<div class="page-heading"><div><span class="eyebrow">OVERVIEW</span>
<h1><?= $user['role']==='admin'?'Dashboard':'My Dashboard' ?></h1>
<p>Here is your academic workload overview.</p></div>
<?php if($user['role']==='admin'): ?>
<a class="btn primary" href="index.php?page=scheduling">＋ Create Schedule</a>
<?php endif; ?></div>
<div class="stats-grid">
<?php foreach($stats as $i=>$s): ?>
<div class="stat-card"><div class="stat-top"><span><?=e($s[0])?></span>
<div class="stat-icon icon-<?=$i%4?>"><?=e($s[2])?></div></div>
<strong class="stat-value"><?=e($s[1])?></strong>
<small><?= $i===0 && $user['role']==='admin'?'Registered faculty':'Current records' ?></small></div>
<?php endforeach; ?>
</div>
<div class="two-column">
<div class="panel">
<div class="panel-head"><div><h3>Upcoming Class Schedule</h3>
<p>Scheduled classes for the current term</p></div>
<a href="index.php?page=<?=$user['role']==='admin'?'scheduling':'schedule'?>" class="text-link">View all →</a></div>
<?php
$sql = "SELECT cs.*,s.code,s.name subject_name,f.full_name,c.room_number,a.section_id
FROM class_schedules cs JOIN teaching_assignments a ON a.id=cs.assignment_id
JOIN subjects s ON s.id=a.subject_id JOIN faculty f ON f.id=a.faculty_id
JOIN classrooms c ON c.id=cs.classroom_id";
if ($user['role'] === 'faculty') $sql .= " WHERE a.faculty_id=".(int)$user['faculty_id'];
$sql .= " ORDER BY FIELD(day_of_week,'Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'),start_time LIMIT 6";
$schedules = rows($conn,$sql);
if (!$schedules) echo '<div class="empty-state">No schedules have been created yet.</div>';
else foreach($schedules as $s): ?>
<div class="schedule-row"><div class="day-box"><?=e(substr($s['day_of_week'],0,3))?>
<strong><?=e(date('g:i',strtotime($s['start_time'])))?></strong></div>
<div class="schedule-info"><strong><?=e($s['code'])?> · <?=e($s['subject_name'])?></strong>
<small><?=e($s['full_name'])?> · <?=e($s['room_number'])?></small></div>
<span class="status approved"><?=e(date('g:i A',strtotime($s['start_time'])))?></span></div>
<?php endforeach; ?>
</div>
<div class="panel">
<div class="panel-head"><div><h3><?= $user['role']==='admin'?'Recent Activity':'My Workload' ?></h3>
<p><?= $user['role']==='admin'?'Latest system records':'Assigned teaching subjects' ?></p></div></div>
<?php
if ($user['role']==='admin') {
    $activity = rows($conn,"SELECT l.*,u.username FROM audit_logs l LEFT JOIN users u ON u.id=l.user_id ORDER BY l.id DESC LIMIT 6");
    if (!$activity) echo '<div class="empty-state">No recent activity.</div>';
    foreach($activity as $a) echo '<div class="activity-row"><span class="activity-dot"></span><div><strong>'.e($a['action']).'</strong><small>'.e($a['username'] ?? 'System').' · '.e($a['details']).'</small></div></div>';
} else {
    $fid = (int)$user['faculty_id'];
    $stmt=$conn->prepare("SELECT s.code,s.name,s.lecture_hours,s.lab_hours,sec.name section_name
      FROM teaching_assignments a JOIN subjects s ON s.id=a.subject_id
      JOIN sections sec ON sec.id=a.section_id WHERE a.faculty_id=?");
    $stmt->bind_param("i",$fid);$stmt->execute();
    foreach($stmt->get_result() as $a) echo '<div class="activity-row"><span class="activity-dot"></span><div><strong>'.e($a['code']).' · '.e($a['name']).'</strong><small>'.e($a['section_name']).' · '.e($a['lecture_hours']+$a['lab_hours']).' hours/week</small></div></div>';
}
?>
</div></div>
<?php
break;

case 'faculty':
    $search = trim($_GET['q'] ?? '');
    $stmt = $conn->prepare(
        "SELECT f.*,d.name department,
         COALESCE((SELECT SUM(s.lecture_hours+s.lab_hours)
          FROM teaching_assignments a JOIN subjects s ON s.id=a.subject_id
          WHERE a.faculty_id=f.id),0) hours
         FROM faculty f LEFT JOIN departments d ON d.id=f.department_id
         WHERE f.full_name LIKE CONCAT('%',?,'%') OR f.faculty_id LIKE CONCAT('%',?,'%')
         ORDER BY f.full_name"
    );
    $stmt->bind_param("ss",$search,$search);$stmt->execute();
    $list=$stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $departments=rows($conn,"SELECT * FROM departments ORDER BY name");
?>
<div class="page-heading"><div><span class="eyebrow">PEOPLE</span><h1>Faculty Management</h1>
<p>Manage faculty records and employment information.</p></div>
<button class="btn primary" onclick="openModal('faculty-modal')">＋ Add Faculty</button></div>
<div class="panel">
<form class="toolbar" method="get"><input type="hidden" name="page" value="faculty">
<input name="q" value="<?=e($search)?>" placeholder="Search faculty name or ID...">
<button class="btn secondary">Search</button></form>
<div class="table-wrap"><table><thead><tr><th>Faculty ID</th><th>Full Name</th><th>Department</th><th>Employment</th><th>Hours/Week</th><th>Status</th><th>Actions</th></tr></thead><tbody>
<?php foreach($list as $r): ?>
<tr><td><?=e($r['faculty_id'])?></td><td><strong><?=e($r['full_name'])?></strong><small><?=e($r['email'])?></small></td><td><?=e($r['department'] ?? '—')?></td><td><?=e($r['employment_type'])?></td><td><?=e($r['hours'])?></td><td><span class="status <?=strtolower(e($r['status']))?>"><?=e($r['status'])?></span></td>
<td class="actions"><button class="btn tiny secondary" onclick='editFaculty(<?=json_encode($r,JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_TAG|JSON_HEX_AMP)?>)'>Edit</button>
<?php postForm('delete_faculty','faculty','<input type="hidden" name="id" value="'.(int)$r['id'].'"><button class="btn tiny danger">Delete</button>'); ?></td></tr>
<?php endforeach; ?>
<?php if(!$list) echo '<tr><td colspan="7" class="empty-cell">No faculty records found.</td></tr>'; ?>
</tbody></table></div></div>
<div class="modal-backdrop" id="faculty-modal"><div class="modal">
<div class="modal-head"><h2 id="faculty-modal-title">Add Faculty</h2><button class="close-btn" onclick="closeModal('faculty-modal')">×</button></div>
<form method="post" class="stack-form">
<input type="hidden" name="csrf" value="<?=e(csrfToken())?>"><input type="hidden" name="action" value="save_faculty"><input type="hidden" name="return_page" value="faculty"><input type="hidden" name="id" id="f-id">
<div class="form-grid"><label>Faculty ID<input name="faculty_id" id="f-faculty_id" required></label>
<label>Full Name<input name="full_name" id="f-full_name" required></label>
<label>Email<input type="email" name="email" id="f-email"></label>
<label>Department<select name="department_id" id="f-department_id"><option value="0">Unassigned</option><?php foreach($departments as $d): ?><option value="<?=$d['id']?>"><?=e($d['name'])?></option><?php endforeach; ?></select></label>
<label>Employment Type<select name="employment_type" id="f-employment_type"><option>Full-time</option><option>Part-time</option></select></label>
<label>Specialization<input name="specialization" id="f-specialization"></label>
<label>Status<select name="status" id="f-status"><option>Active</option><option>Inactive</option></select></label></div>
<div class="modal-actions"><button type="button" class="btn secondary" onclick="closeModal('faculty-modal')">Cancel</button><button class="btn primary">Save Faculty</button></div>
</form></div></div>
<?php
break;

case 'departments':
    $list=rows($conn,"SELECT d.*,(SELECT COUNT(*) FROM faculty f WHERE f.department_id=d.id) faculty_count FROM departments d ORDER BY d.name");
?>
<div class="page-heading"><div><span class="eyebrow">ACADEMIC SETUP</span><h1>Departments</h1><p>Manage academic departments.</p></div></div>
<div class="panel"><h3 id="department-form-title">Add Department</h3><form method="post" class="inline-create" id="department-form">
<input type="hidden" name="csrf" value="<?=e(csrfToken())?>"><input type="hidden" name="action" value="save_department"><input type="hidden" name="return_page" value="departments"><input type="hidden" name="id" id="department-id" value="0">
<input name="code" id="department-code" placeholder="Department code" required><input name="name" id="department-name" placeholder="Department name" required><input name="department_head" id="department-head" placeholder="Department head"><button class="btn primary" id="department-submit">Add Department</button><button type="button" class="btn secondary" id="department-cancel" onclick="cancelEdit('department')" hidden>Cancel Edit</button></form>
<div class="table-wrap"><table><thead><tr><th>Code</th><th>Department</th><th>Department Head</th><th>Faculty Count</th><th>Actions</th></tr></thead><tbody><?php foreach($list as $r): ?><tr><td><?=e($r['code'])?></td><td><?=e($r['name'])?></td><td><?=e($r['department_head']??'—')?></td><td><?=e($r['faculty_count'])?></td><td class="action-cell"><button type="button" class="btn tiny secondary" onclick='editRecord("department", <?=json_encode($r, JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_TAG|JSON_HEX_AMP)?>)'>Edit</button><form method="post" class="inline-form" onsubmit="return confirm('Delete this department? This is only allowed when no faculty or subjects reference it.');"><input type="hidden" name="csrf" value="<?=e(csrfToken())?>"><input type="hidden" name="action" value="delete_department"><input type="hidden" name="return_page" value="departments"><input type="hidden" name="id" value="<?=$r['id']?>"><button class="btn tiny danger">Delete</button></form></td></tr><?php endforeach; if(!$list) echo '<tr><td colspan="5" class="empty-cell">No departments yet.</td></tr>'; ?></tbody></table></div></div>
<?php
break;

case 'subjects':
    $list=rows($conn,"SELECT s.*,d.name department FROM subjects s LEFT JOIN departments d ON d.id=s.department_id ORDER BY s.code");
    $departments=rows($conn,"SELECT * FROM departments ORDER BY name");
?>
<div class="page-heading"><div><span class="eyebrow">ACADEMIC SETUP</span><h1>Subjects</h1><p>Manage subject codes, units, and contact hours.</p></div></div>
<div class="panel"><h3 id="subject-form-title">Add Subject</h3><form method="post" class="inline-create" id="subject-form">
<input type="hidden" name="csrf" value="<?=e(csrfToken())?>"><input type="hidden" name="action" value="save_subject"><input type="hidden" name="return_page" value="subjects"><input type="hidden" name="id" id="subject-id" value="0">
<input name="code" id="subject-code" placeholder="Subject code" required><input name="name" id="subject-name" placeholder="Subject name" required><input type="number" step=".5" min="0" name="units" id="subject-units" value="3" placeholder="Units" required><input type="number" step=".5" min="0" name="lecture_hours" id="subject-lecture" value="3" placeholder="Lecture hours" required><input type="number" step=".5" min="0" name="lab_hours" id="subject-lab" value="0" placeholder="Lab hours" required><select name="department_id" id="subject-department"><option value="0">Department</option><?php foreach($departments as $d): ?><option value="<?=$d['id']?>"><?=e($d['name'])?></option><?php endforeach; ?></select><button class="btn primary" id="subject-submit">Add Subject</button><button type="button" class="btn secondary" id="subject-cancel" onclick="cancelEdit('subject')" hidden>Cancel Edit</button></form>
<div class="table-wrap"><table><thead><tr><th>Code</th><th>Subject</th><th>Units</th><th>Lecture</th><th>Lab</th><th>Department</th><th>Actions</th></tr></thead><tbody><?php foreach($list as $r): ?><tr><td><?=e($r['code'])?></td><td><?=e($r['name'])?></td><td><?=e($r['units'])?></td><td><?=e($r['lecture_hours'])?></td><td><?=e($r['lab_hours'])?></td><td><?=e($r['department']??'—')?></td><td class="action-cell"><button type="button" class="btn tiny secondary" onclick='editRecord("subject", <?=json_encode($r, JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_TAG|JSON_HEX_AMP)?>)'>Edit</button><form method="post" class="inline-form" onsubmit="return confirm('Delete this subject? This is only allowed when no teaching assignments reference it.');"><input type="hidden" name="csrf" value="<?=e(csrfToken())?>"><input type="hidden" name="action" value="delete_subject"><input type="hidden" name="return_page" value="subjects"><input type="hidden" name="id" value="<?=$r['id']?>"><button class="btn tiny danger">Delete</button></form></td></tr><?php endforeach; if(!$list) echo '<tr><td colspan="7" class="empty-cell">No subjects yet.</td></tr>'; ?></tbody></table></div></div>
<?php
break;

case 'sections':
    $list=rows($conn,"SELECT * FROM sections ORDER BY academic_year,semester,name");
?>
<div class="page-heading"><div><span class="eyebrow">ACADEMIC SETUP</span><h1>Sections</h1><p>Manage programs and class sections.</p></div></div>
<div class="panel"><h3 id="section-form-title">Add Section</h3><form method="post" class="inline-create" id="section-form"><input type="hidden" name="csrf" value="<?=e(csrfToken())?>"><input type="hidden" name="action" value="save_section"><input type="hidden" name="return_page" value="sections"><input type="hidden" name="id" id="section-id" value="0"><input name="name" id="section-name" placeholder="Section name" required><input name="program" id="section-program" placeholder="Program" required><input name="year_level" id="section-year" placeholder="Year level" required><input name="academic_year" id="section-ay" value="2026-2027" required><select name="semester" id="section-semester"><option>1st Semester</option><option>2nd Semester</option><option>Summer</option></select><button class="btn primary" id="section-submit">Add Section</button><button type="button" class="btn secondary" id="section-cancel" onclick="cancelEdit('section')" hidden>Cancel Edit</button></form>
<div class="table-wrap"><table><thead><tr><th>Section</th><th>Program</th><th>Year Level</th><th>Academic Year</th><th>Semester</th><th>Actions</th></tr></thead><tbody><?php foreach($list as $r): ?><tr><td><?=e($r['name'])?></td><td><?=e($r['program'])?></td><td><?=e($r['year_level'])?></td><td><?=e($r['academic_year'])?></td><td><?=e($r['semester'])?></td><td class="action-cell"><button type="button" class="btn tiny secondary" onclick='editRecord("section", <?=json_encode($r, JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_TAG|JSON_HEX_AMP)?>)'>Edit</button><form method="post" class="inline-form" onsubmit="return confirm('Delete this section? This is only allowed when no teaching assignments reference it.');"><input type="hidden" name="csrf" value="<?=e(csrfToken())?>"><input type="hidden" name="action" value="delete_section"><input type="hidden" name="return_page" value="sections"><input type="hidden" name="id" value="<?=$r['id']?>"><button class="btn tiny danger">Delete</button></form></td></tr><?php endforeach; if(!$list) echo '<tr><td colspan="6" class="empty-cell">No sections yet.</td></tr>'; ?></tbody></table></div></div>
<?php
break;

case 'rooms':
    $list=rows($conn,"SELECT * FROM classrooms ORDER BY room_number");
?>
<div class="page-heading"><div><span class="eyebrow">RESOURCES</span><h1>Classrooms</h1><p>Manage room capacity and availability.</p></div></div>
<div class="panel"><h3 id="room-form-title">Add Classroom</h3><form method="post" class="inline-create" id="room-form"><input type="hidden" name="csrf" value="<?=e(csrfToken())?>"><input type="hidden" name="action" value="save_room"><input type="hidden" name="return_page" value="rooms"><input type="hidden" name="id" id="room-id" value="0"><input name="room_number" id="room-number" placeholder="Room number" required><input name="building" id="room-building" placeholder="Building"><select name="room_type" id="room-type"><option>Lecture</option><option>Laboratory</option><option>Other</option></select><input type="number" name="capacity" id="room-capacity" min="1" value="40" required><input name="equipment" id="room-equipment" placeholder="Equipment"><select name="status" id="room-status"><option>Available</option><option>Unavailable</option></select><button class="btn primary" id="room-submit">Add Room</button><button type="button" class="btn secondary" id="room-cancel" onclick="cancelEdit('room')" hidden>Cancel Edit</button></form>
<div class="table-wrap"><table><thead><tr><th>Room</th><th>Building</th><th>Type</th><th>Capacity</th><th>Equipment</th><th>Status</th><th>Actions</th></tr></thead><tbody><?php foreach($list as $r): ?><tr><td><?=e($r['room_number'])?></td><td><?=e($r['building']??'—')?></td><td><?=e($r['room_type'])?></td><td><?=e($r['capacity'])?></td><td><?=e($r['equipment']??'—')?></td><td><span class="status"><?=e($r['status'])?></span></td><td class="action-cell"><button type="button" class="btn tiny secondary" onclick='editRecord("room", <?=json_encode($r, JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_TAG|JSON_HEX_AMP)?>)'>Edit</button><form method="post" class="inline-form" onsubmit="return confirm('Delete this classroom? This is only allowed when no class schedules reference it.');"><input type="hidden" name="csrf" value="<?=e(csrfToken())?>"><input type="hidden" name="action" value="delete_room"><input type="hidden" name="return_page" value="rooms"><input type="hidden" name="id" value="<?=$r['id']?>"><button class="btn tiny danger">Delete</button></form></td></tr><?php endforeach; if(!$list) echo '<tr><td colspan="7" class="empty-cell">No classrooms yet.</td></tr>'; ?></tbody></table></div></div>
<?php
break;

case 'workload':
    $faculties=rows($conn,"SELECT id,faculty_id,full_name FROM faculty WHERE status='Active' ORDER BY full_name");
    $subjects=rows($conn,"SELECT * FROM subjects ORDER BY code");
    $sections=rows($conn,"SELECT * FROM sections ORDER BY name");
    $sql="SELECT a.*,f.full_name,f.faculty_id,s.code,s.name subject_name,
      s.lecture_hours,s.lab_hours,sec.name section_name
      FROM teaching_assignments a JOIN faculty f ON f.id=a.faculty_id
      JOIN subjects s ON s.id=a.subject_id JOIN sections sec ON sec.id=a.section_id";
    if ($user['role']==='faculty') $sql.=" WHERE a.faculty_id=".(int)$user['faculty_id'];
    $sql.=" ORDER BY f.full_name,s.code";
    $list=rows($conn,$sql);
?>
<div class="page-heading"><div><span class="eyebrow">FACULTY ASSIGNMENTS</span><h1>Faculty Workload</h1><p>Assign subjects and track weekly teaching hours.</p></div></div>
<?php if($user['role']==='admin'): ?><div class="panel"><h3>Assign Teaching Load</h3>
<form method="post" class="inline-create"><input type="hidden" name="csrf" value="<?=e(csrfToken())?>"><input type="hidden" name="action" value="assign_workload"><input type="hidden" name="return_page" value="workload">
<select name="faculty_id" required><option value="">Select faculty</option><?php foreach($faculties as $f): ?><option value="<?=$f['id']?>"><?=e($f['faculty_id'].' — '.$f['full_name'])?></option><?php endforeach; ?></select>
<select name="subject_id" required><option value="">Select subject</option><?php foreach($subjects as $s): ?><option value="<?=$s['id']?>"><?=e($s['code'].' — '.$s['name'])?></option><?php endforeach; ?></select>
<select name="section_id" required><option value="">Select section</option><?php foreach($sections as $s): ?><option value="<?=$s['id']?>"><?=e($s['name'])?></option><?php endforeach; ?></select>
<input name="academic_year" value="2026-2027" required><select name="semester"><option>1st Semester</option><option>2nd Semester</option><option>Summer</option></select><button class="btn primary">Assign Workload</button></form></div><?php endif; ?>
<div class="panel"><div class="panel-head"><div><h3>Workload Assignments</h3><p>Weekly hours are calculated from subject contact hours.</p></div><button class="btn secondary" onclick="window.print()">Print Report</button></div>
<div class="table-wrap"><table><thead><tr><th>Faculty</th><th>Subject</th><th>Section</th><th>Lecture</th><th>Lab</th><th>Total Hours</th><th>Status</th></tr></thead><tbody>
<?php $total=0; foreach($list as $r): $h=(float)$r['lecture_hours']+(float)$r['lab_hours']; $total+=$h; ?>
<tr><td><?=e($r['full_name'])?></td><td><?=e($r['code'].' — '.$r['subject_name'])?></td><td><?=e($r['section_name'])?></td><td><?=e($r['lecture_hours'])?></td><td><?=e($r['lab_hours'])?></td><td><strong><?=e($h)?></strong></td><td><span class="status <?=strtolower(e($r['status']))?>"><?=e($r['status'])?></span></td></tr>
<?php endforeach; if(!$list) echo '<tr><td colspan="7" class="empty-cell">No workload assignments yet.</td></tr>'; ?>
</tbody></table></div><div class="report-total">Displayed assignment hours: <strong><?=e($total)?> hours</strong></div></div>
<?php
break;

case 'scheduling':
case 'schedule':
    $isFaculty=$user['role']==='faculty';
    $assignSql="SELECT a.id,a.faculty_id,a.academic_year,a.semester,f.full_name,
        s.code,s.name subject_name,s.units,sec.name section_name,sec.program,
        sec.year_level FROM teaching_assignments a
        JOIN faculty f ON f.id=a.faculty_id
        JOIN subjects s ON s.id=a.subject_id
        JOIN sections sec ON sec.id=a.section_id";
    if($isFaculty) $assignSql.=" WHERE a.faculty_id=".(int)$user['faculty_id'];
    $assignments=rows($conn,$assignSql." ORDER BY f.full_name,a.academic_year,a.semester,s.code,sec.name");
    $facultyOptions=rows($conn,"SELECT id,full_name,faculty_id FROM faculty WHERE status='Active' ORDER BY full_name");
    $rooms=rows($conn,"SELECT * FROM classrooms WHERE status='Available' ORDER BY room_number");
    $sql="SELECT cs.*,s.code,s.name subject_name,s.units,f.full_name,
      sec.name section_name,sec.program,sec.year_level,a.academic_year,a.semester,
      c.room_number,a.faculty_id FROM class_schedules cs
      JOIN teaching_assignments a ON a.id=cs.assignment_id
      JOIN subjects s ON s.id=a.subject_id JOIN faculty f ON f.id=a.faculty_id
      JOIN sections sec ON sec.id=a.section_id JOIN classrooms c ON c.id=cs.classroom_id";
    if($isFaculty) $sql.=" WHERE a.faculty_id=".(int)$user['faculty_id'];
    $sql.=" ORDER BY FIELD(day_of_week,'Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'),start_time";
    $list=rows($conn,$sql);
    $days=['Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'];
?>
<div class="page-heading"><div><span class="eyebrow">TIMETABLE</span><h1><?=$isFaculty?'My Schedule':'Academic Scheduling'?></h1><p><?=$isFaculty?'View your weekly teaching schedule.':'Build a weekly schedule batch and validate faculty, section, and classroom conflicts before saving.'?></p></div><button class="btn secondary" onclick="window.print()">Print Timetable</button></div>
<?php if(!$isFaculty): ?>
<div class="panel">
    <div class="panel-head"><div><h3>Create Weekly Schedule</h3><p>Select a faculty member, then add one or more rows using that faculty member's existing Faculty Workload assignments.</p></div></div>
    <form method="post" class="inline-create" id="academic-schedule-form">
        <input type="hidden" name="csrf" value="<?=e(csrfToken())?>">
        <input type="hidden" name="action" value="save_schedule">
        <input type="hidden" name="return_page" value="scheduling">
        <label style="flex-basis:100%;">Faculty Member
            <select name="faculty_id" id="schedule-faculty" required><option value="">Select faculty member</option><?php foreach($facultyOptions as $f): ?><option value="<?=$f['id']?>"><?=e($f['faculty_id'].' — '.$f['full_name'])?></option><?php endforeach; ?></select>
        </label>
        <div id="schedule-workload-details" class="muted" style="flex-basis:100%;" aria-live="polite">Choose a faculty member to load their existing workload assignments.</div>
        <div id="schedule-rows" style="display:grid;gap:12px;width:100%;flex-basis:100%;">
            <div class="schedule-batch-row" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:10px;padding:14px;border:1px solid var(--border,#e4e9f1);border-radius:12px;">
                <label>Teaching Assignment<select name="assignment_id[]" class="schedule-assignment" required disabled><option value="">Select faculty first</option><?php foreach($assignments as $a): ?><option value="<?=$a['id']?>" data-faculty="<?=$a['faculty_id']?>" data-units="<?=e($a['units'])?>" data-program="<?=e($a['program'])?>" data-section="<?=e($a['section_name'])?>" data-year="<?=e($a['year_level'])?>" data-ay="<?=e($a['academic_year'])?>" data-semester="<?=e($a['semester'])?>"><?=e($a['code'].' — '.$a['subject_name'].' · '.$a['section_name'].' · '.$a['academic_year'].' '.$a['semester'])?></option><?php endforeach; ?></select></label>
                <label>Available Classroom<select name="classroom_id[]" required><option value="">Select classroom</option><?php foreach($rooms as $r): ?><option value="<?=$r['id']?>"><?=e($r['room_number'].' · '.$r['building'].' · '.$r['room_type'].' · Capacity '.$r['capacity'])?></option><?php endforeach; ?></select></label>
                <label>Day<select name="day_of_week[]" required><?php foreach($days as $d): ?><option><?=e($d)?></option><?php endforeach; ?></select></label>
                <label>Start Time<input type="time" name="start_time[]" required></label>
                <label>End Time<input type="time" name="end_time[]" required></label>
                <div style="display:flex;align-items:end;"><button type="button" class="btn tiny danger remove-schedule-row" hidden>Remove Row</button></div>
            </div>
        </div>
        <div style="display:flex;gap:10px;flex-wrap:wrap;flex-basis:100%;">
            <button type="button" class="btn secondary" id="add-schedule-row">＋ Add Schedule Row</button>
            <button type="submit" class="btn primary">Generate Weekly Schedule</button>
        </div>
    </form>
</div>
<?php endif; ?>
<div class="panel"><div class="panel-head"><div><h3>Weekly Timetable</h3><p>Scheduled classes by day and time, including subject units and academic term.</p></div><span class="term-chip">Monday–Saturday</span></div>
<div class="table-wrap"><table class="timetable"><thead><tr><th>Day</th><th>Time</th><th>Subject</th><th>Units</th><th>Faculty</th><th>Program / Section</th><th>Classroom</th><th>Academic Year / Semester</th><?php if(!$isFaculty): ?><th>Action</th><?php endif; ?></tr></thead><tbody>
<?php foreach($list as $s): ?><tr><td><strong><?=e($s['day_of_week'])?></strong></td><td><?=e(date('g:i A',strtotime($s['start_time'])))?> – <?=e(date('g:i A',strtotime($s['end_time'])))?></td><td><strong><?=e($s['code'].' — '.$s['subject_name'])?></strong></td><td><?=e($s['units'])?></td><td><?=e($s['full_name'])?></td><td><?=e($s['program'].' · '.$s['section_name'])?><small><?=e($s['year_level'])?></small></td><td><?=e($s['room_number'])?></td><td><?=e($s['academic_year'].' · '.$s['semester'])?></td>
<?php if(!$isFaculty): ?><td><?php postForm('delete_schedule','scheduling','<input type="hidden" name="id" value="'.(int)$s['id'].'"><button class="btn tiny danger" onclick="return confirm(&quot;Delete this schedule?&quot;)">Delete</button>'); ?></td><?php endif; ?></tr><?php endforeach; ?>
<?php if(!$list) echo '<tr><td colspan="'.($isFaculty?8:9).'" class="empty-cell">No classes scheduled yet.</td></tr>'; ?>
</tbody></table></div></div>
<?php if(!$isFaculty): ?>
<script>
(function(){
    const facultySelect=document.getElementById('schedule-faculty');
    const rowsContainer=document.getElementById('schedule-rows');
    const details=document.getElementById('schedule-workload-details');
    const addButton=document.getElementById('add-schedule-row');
    const form=document.getElementById('academic-schedule-form');
    if(!facultySelect||!rowsContainer||!details||!addButton||!form)return;
    const originalOptions=Array.from(rowsContainer.querySelector('.schedule-assignment').options).slice(1).map(o=>({value:o.value,text:o.textContent,faculty:o.dataset.faculty,units:o.dataset.units,program:o.dataset.program,section:o.dataset.section,year:o.dataset.year,ay:o.dataset.ay,semester:o.dataset.semester}));
    const rowTemplate=rowsContainer.firstElementChild.cloneNode(true);
    function populateAssignmentSelect(select){
        const selectedFaculty=facultySelect.value;
        select.innerHTML='';
        const placeholder=document.createElement('option');placeholder.value='';placeholder.textContent=selectedFaculty?'Select workload assignment':'Select faculty first';select.appendChild(placeholder);
        originalOptions.filter(o=>o.faculty===selectedFaculty).forEach(o=>{const opt=document.createElement('option');opt.value=o.value;opt.textContent=o.text;Object.assign(opt.dataset,{faculty:o.faculty,units:o.units,program:o.program,section:o.section,year:o.year,ay:o.ay,semester:o.semester});select.appendChild(opt);});
        select.disabled=!selectedFaculty;
    }
    function refreshRows(){
        rowsContainer.querySelectorAll('.schedule-assignment').forEach(populateAssignmentSelect);
        const hasAssignments=originalOptions.some(o=>o.faculty===facultySelect.value);
        details.textContent=!facultySelect.value?'Choose a faculty member to load their existing workload assignments.':(hasAssignments?'Select an assignment in each row. Only assignments already registered in Faculty Workload are available.':'This faculty member has no teaching assignments. Add assignments in Faculty Workload first.');
    }
    function updateRemoveButtons(){const all=rowsContainer.querySelectorAll('.schedule-batch-row');all.forEach(row=>{const btn=row.querySelector('.remove-schedule-row');btn.hidden=all.length===1;});}
    facultySelect.addEventListener('change',refreshRows);
    rowsContainer.addEventListener('change',function(event){if(!event.target.matches('.schedule-assignment'))return;const option=event.target.selectedOptions[0];if(option&&option.value){details.textContent='Selected workload: '+option.textContent+' | Units: '+(option.dataset.units||'—')+' | Program: '+(option.dataset.program||'—')+' | Year Level: '+(option.dataset.year||'—')+' | Academic Year: '+(option.dataset.ay||'—')+' | Semester: '+(option.dataset.semester||'—');}});
    rowsContainer.addEventListener('click',function(event){const button=event.target.closest('.remove-schedule-row');if(!button)return;button.closest('.schedule-batch-row').remove();updateRemoveButtons();});
    addButton.addEventListener('click',function(){if(rowsContainer.querySelectorAll('.schedule-batch-row').length>=60){alert('You can add up to 60 schedule rows per batch.');return;}const row=rowTemplate.cloneNode(true);row.querySelectorAll('input').forEach(input=>input.value='');row.querySelectorAll('select').forEach(select=>{if(select.name==='day_of_week[]')select.selectedIndex=0;else select.selectedIndex=0;});rowsContainer.appendChild(row);refreshRows();updateRemoveButtons();});
    form.addEventListener('submit',function(event){if(!facultySelect.value){event.preventDefault();alert('Select a faculty member first.');return;}for(const row of rowsContainer.querySelectorAll('.schedule-batch-row')){const start=row.querySelector('[name="start_time[]"]').value,end=row.querySelector('[name="end_time[]"]').value;if(!row.querySelector('[name="assignment_id[]"]').value||!row.querySelector('[name="classroom_id[]"]').value||!start||!end||start>=end){event.preventDefault();alert('Complete every schedule row and ensure each end time is later than its start time.');return;}}});
    refreshRows();updateRemoveButtons();
})();
</script>
<?php endif; ?>
<?php
break;

case 'requests':
case 'myrequests':
    $isFaculty=$user['role']==='faculty';
    $requestsSql="SELECT r.*,f.full_name FROM schedule_requests r JOIN faculty f ON f.id=r.faculty_id";
    if($isFaculty) $requestsSql.=" WHERE r.faculty_id=".(int)$user['faculty_id'];
    $requests=rows($conn,$requestsSql." ORDER BY r.created_at DESC");
    $ownSchedules=[];
    if($isFaculty) {
        $fid=(int)$user['faculty_id'];
        $ownSchedules=rows($conn,"SELECT cs.id,cs.day_of_week,cs.start_time,cs.end_time,s.code
          FROM class_schedules cs JOIN teaching_assignments a ON a.id=cs.assignment_id
          JOIN subjects s ON s.id=a.subject_id WHERE a.faculty_id=$fid");
    }
?>
<div class="page-heading"><div><span class="eyebrow">REQUESTS</span><h1>Schedule Change Requests</h1><p>Submit and review timetable change requests.</p></div></div>
<?php if($isFaculty): ?><div class="panel"><h3>Submit a Request</h3><form method="post" class="inline-create">
<input type="hidden" name="csrf" value="<?=e(csrfToken())?>"><input type="hidden" name="action" value="submit_request"><input type="hidden" name="return_page" value="myrequests">
<select name="schedule_id"><option value="0">Select current schedule (optional)</option><?php foreach($ownSchedules as $s): ?><option value="<?=$s['id']?>"><?=e($s['code'].' · '.$s['day_of_week'].' · '.date('g:i A',strtotime($s['start_time'])))?></option><?php endforeach; ?></select>
<select name="requested_day"><?php foreach(['Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'] as $d): ?><option><?=e($d)?></option><?php endforeach; ?></select>
<label>Requested start<input type="time" name="requested_start" required></label><label>Requested end<input type="time" name="requested_end" required></label>
<input name="reason" placeholder="Reason for request" required><button class="btn primary">Submit Request</button></form></div><?php endif; ?>
<div class="panel"><div class="table-wrap"><table><thead><tr><th>Request</th><?php if(!$isFaculty): ?><th>Faculty</th><?php endif; ?><th>Requested Schedule</th><th>Reason</th><th>Date</th><th>Status</th><?php if(!$isFaculty): ?><th>Decision</th><?php endif; ?></tr></thead><tbody>
<?php foreach($requests as $r): ?><tr><td>#<?=e($r['id'])?></td><?php if(!$isFaculty): ?><td><?=e($r['full_name'])?></td><?php endif; ?><td><?=e($r['requested_day'])?><small><?=e(date('g:i A',strtotime($r['requested_start'])).' – '.date('g:i A',strtotime($r['requested_end'])))?></small></td><td><?=e($r['reason'])?><small><?=e($r['remarks'])?></small></td><td><?=e(date('M j, Y',strtotime($r['created_at'])))?></td><td><span class="status <?=strtolower(e($r['status']))?>"><?=e($r['status'])?></span></td>
<?php if(!$isFaculty): ?><td><?php if($r['status']==='Pending'): ?><form method="post" class="decision-form"><input type="hidden" name="csrf" value="<?=e(csrfToken())?>"><input type="hidden" name="action" value="request_decision"><input type="hidden" name="return_page" value="requests"><input type="hidden" name="id" value="<?=$r['id']?>"><input name="remarks" placeholder="Remarks"><button name="status" value="Approved" class="btn tiny primary">Approve</button><button name="status" value="Rejected" class="btn tiny danger">Reject</button></form><?php else: ?>—<?php endif; ?></td><?php endif; ?></tr><?php endforeach; ?>
<?php if(!$requests) echo '<tr><td colspan="7" class="empty-cell">No requests submitted.</td></tr>'; ?>
</tbody></table></div></div>
<?php
break;

case 'profile':
    $fid=(int)($user['faculty_id']??0);
    $stmt=$conn->prepare("SELECT f.*,d.name department FROM faculty f LEFT JOIN departments d ON d.id=f.department_id WHERE f.id=?");
    $stmt->bind_param("i",$fid);$stmt->execute();$r=$stmt->get_result()->fetch_assoc();
?>
<div class="page-heading"><div><span class="eyebrow">ACCOUNT</span><h1>My Profile</h1><p>Your faculty information.</p></div></div>
<div class="panel profile-panel"><?php if($r): ?><div class="profile-avatar"><?=e(strtoupper(substr($r['full_name'],0,1)))?></div><h2><?=e($r['full_name'])?></h2><p class="muted"><?=e($r['faculty_id'])?></p><div class="profile-grid"><?php foreach(['email'=>'Email','department'=>'Department','employment_type'=>'Employment Type','specialization'=>'Specialization','status'=>'Status'] as $key=>$label): ?><div><small><?=e($label)?></small><strong><?=e($r[$key]??'—')?></strong></div><?php endforeach; ?></div><?php else: ?><div class="empty-state">No faculty profile is linked to this account. Ask the admin to link one.</div><?php endif; ?></div>
<?php
break;

case 'users':
    $list=rows($conn,"SELECT u.id,u.username,u.role,u.created_at,f.full_name FROM users u LEFT JOIN faculty f ON f.id=u.faculty_id ORDER BY u.id DESC");
    $faculties=rows($conn,"SELECT id,faculty_id,full_name FROM faculty ORDER BY full_name");
?>
<div class="page-heading"><div><span class="eyebrow">ACCESS CONTROL</span><h1>User Accounts</h1><p>Create login accounts and assign roles.</p></div></div>
<div class="panel"><h3>Create Account</h3><form method="post" class="inline-create"><input type="hidden" name="csrf" value="<?=e(csrfToken())?>"><input type="hidden" name="action" value="create_user"><input type="hidden" name="return_page" value="users"><input name="username" placeholder="Username" required><input type="password" name="password" placeholder="Password (8+ characters)" minlength="8" required><select name="role"><option value="faculty">Faculty</option><option value="admin">Admin</option></select><select name="faculty_id"><option value="0">Link faculty (optional)</option><?php foreach($faculties as $f): ?><option value="<?=$f['id']?>"><?=e($f['faculty_id'].' — '.$f['full_name'])?></option><?php endforeach; ?></select><button class="btn primary">Create Account</button></form>
<div class="table-wrap"><table><thead><tr><th>Username</th><th>Name</th><th>Role</th><th>Created</th></tr></thead><tbody><?php foreach($list as $r): ?><tr><td><?=e($r['username'])?></td><td><?=e($r['full_name']??'—')?></td><td><?=e(ucfirst($r['role']))?></td><td><?=e($r['created_at'])?></td></tr><?php endforeach; ?></tbody></table></div></div>
<?php
break;

case 'reports':
    $report=rows($conn,"SELECT f.faculty_id,f.full_name,d.name department,
      COALESCE(SUM(s.lecture_hours+s.lab_hours),0) hours,
      COUNT(a.id) assignments FROM faculty f LEFT JOIN departments d ON d.id=f.department_id
      LEFT JOIN teaching_assignments a ON a.faculty_id=f.id
      LEFT JOIN subjects s ON s.id=a.subject_id GROUP BY f.id ORDER BY f.full_name");
?>
<div class="page-heading"><div><span class="eyebrow">ANALYTICS</span><h1>Reports</h1><p>Workload summaries and academic scheduling reports.</p></div><button class="btn primary" onclick="window.print()">Print / Save PDF</button></div>
<div class="stats-grid"><div class="stat-card"><span>Faculty</span><strong class="stat-value"><?=countRows($conn,'faculty')?></strong></div><div class="stat-card"><span>Subjects</span><strong class="stat-value"><?=countRows($conn,'subjects')?></strong></div><div class="stat-card"><span>Schedules</span><strong class="stat-value"><?=countRows($conn,'class_schedules')?></strong></div><div class="stat-card"><span>Rooms</span><strong class="stat-value"><?=countRows($conn,'classrooms')?></strong></div></div>
<div class="panel"><div class="panel-head"><div><h3>Faculty Workload Summary</h3><p>Calculated from assigned subject contact hours.</p></div></div><div class="table-wrap"><table><thead><tr><th>Faculty ID</th><th>Name</th><th>Department</th><th>Assignments</th><th>Hours/Week</th></tr></thead><tbody><?php foreach($report as $r): ?><tr><td><?=e($r['faculty_id'])?></td><td><?=e($r['full_name'])?></td><td><?=e($r['department']??'—')?></td><td><?=e($r['assignments'])?></td><td><strong><?=e($r['hours'])?></strong></td></tr><?php endforeach; ?></tbody></table></div></div>
<?php
break;
}
?>
<footer class="footer">Lyceum of Southern Luzon College · Faculty Workload & Academic Scheduling System</footer>
</div>
</main>
</div>
<?php endif; ?>

<script>
function editRecord(type, record) {
    const fields = {
        department: {id:'department-id', title:'department-form-title', submit:'department-submit', cancel:'department-cancel', values:{code:'department-code', name:'department-name', department_head:'department-head'}, label:'Update Department'},
        subject: {id:'subject-id', title:'subject-form-title', submit:'subject-submit', cancel:'subject-cancel', values:{code:'subject-code', name:'subject-name', units:'subject-units', lecture_hours:'subject-lecture', lab_hours:'subject-lab', department_id:'subject-department'}, label:'Update Subject'},
        section: {id:'section-id', title:'section-form-title', submit:'section-submit', cancel:'section-cancel', values:{name:'section-name', program:'section-program', year_level:'section-year', academic_year:'section-ay', semester:'section-semester'}, label:'Update Section'},
        room: {id:'room-id', title:'room-form-title', submit:'room-submit', cancel:'room-cancel', values:{room_number:'room-number', building:'room-building', room_type:'room-type', capacity:'room-capacity', equipment:'room-equipment', status:'room-status'}, label:'Update Classroom'}
    };
    const config = fields[type];
    if (!config) return;
    document.getElementById(config.id).value = record.id || 0;
    Object.entries(config.values).forEach(([key, elementId]) => {
        const element = document.getElementById(elementId);
        if (element) element.value = record[key] == null ? '' : record[key];
    });
    document.getElementById(config.title).textContent = 'Edit ' + config.label.replace('Update ', '');
    document.getElementById(config.submit).textContent = config.label;
    document.getElementById(config.cancel).hidden = false;
    document.getElementById(type + '-form').scrollIntoView({behavior:'smooth', block:'center'});
}
function cancelEdit(type) {
    const form = document.getElementById(type + '-form');
    if (!form) return;
    form.reset();
    document.getElementById(type + '-id').value = '0';
    const defaults = {
        department: {title:'Add Department', submit:'Add Department', cancel:'department-cancel'},
        subject: {title:'Add Subject', submit:'Add Subject', cancel:'subject-cancel'},
        section: {title:'Add Section', submit:'Add Section', cancel:'section-cancel'},
        room: {title:'Add Classroom', submit:'Add Room', cancel:'room-cancel'}
    }[type];
    document.getElementById(type + '-form-title').textContent = defaults.title;
    document.getElementById(type + '-submit').textContent = defaults.submit;
    document.getElementById(defaults.cancel).hidden = true;
}
</script>

</body>
</html>
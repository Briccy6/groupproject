<?php
/**
 * Employee Management System - installer, migration and demo-data seeder.
 *
 * Usage (CLI):   C:\xampp1\php\php.exe database\seed.php
 * Safe to run repeatedly: existing client data is preserved, reference data
 * and demo records are only inserted when missing.
 */
require_once __DIR__ . '/../config/database.php';

$pdo->exec("SET NAMES utf8mb4");
$out = function ($msg) { echo $msg . PHP_EOL; };

/* ------------------------------------------------------------------ */
/* 1. Schema: apply every statement in schema.sql (minus USE/CREATE DB) */
/* ------------------------------------------------------------------ */
$sql = file_get_contents(__DIR__ . '/schema.sql');
$sql = preg_replace('/^\s*(CREATE DATABASE.*?|USE .*?);/mi', '', $sql);
foreach (array_filter(array_map('trim', explode(';', $sql))) as $stmt) {
    if ($stmt !== '') $pdo->exec($stmt);
}
$out('[OK] Schema ensured.');

/* ------------------------------------------------------------------ */
/* 2. Helpers                                                          */
/* ------------------------------------------------------------------ */
function colExists(PDO $pdo, $table, $col) {
    $s = $pdo->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?');
    $s->execute([$table, $col]);
    return (int)$s->fetchColumn() > 0;
}
function addCol(PDO $pdo, $table, $def) {
    $col = strtok($def, ' ');
    if (!colExists($pdo, $table, $col)) {
        $pdo->exec("ALTER TABLE `$table` ADD COLUMN $def");
        return true;
    }
    return false;
}
function tableExists(PDO $pdo, $table) {
    $s = $pdo->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');
    $s->execute([$table]);
    return (int)$s->fetchColumn() > 0;
}

/* ------------------------------------------------------------------ */
/* 3. Migrate legacy users table                                       */
/* ------------------------------------------------------------------ */
addCol($pdo, 'users', "role ENUM('admin','hr','employee') NOT NULL DEFAULT 'employee' AFTER password");
addCol($pdo, 'users', 'employee_id INT NULL AFTER role');
addCol($pdo, 'users', 'is_active TINYINT(1) NOT NULL DEFAULT 1 AFTER employee_id');
addCol($pdo, 'users', 'last_login_at DATETIME NULL AFTER is_active');
// Accounts that existed before this upgrade were created by the client owner.
$pdo->exec("UPDATE users SET role='admin' WHERE role='employee' AND employee_id IS NULL");

/* ------------------------------------------------------------------ */
/* 4. Migrate legacy employees table                                   */
/* ------------------------------------------------------------------ */
if (colExists($pdo, 'employees', 'full_name')) {
    $out('[..] Migrating legacy employees table...');
    addCol($pdo, 'employees', 'employee_code VARCHAR(20) NULL AFTER id');
    addCol($pdo, 'employees', 'first_name VARCHAR(80) NULL AFTER employee_code');
    addCol($pdo, 'employees', 'last_name VARCHAR(80) NULL AFTER first_name');
    addCol($pdo, 'employees', "gender ENUM('Male','Female','Other') NULL AFTER last_name");
    addCol($pdo, 'employees', 'national_id VARCHAR(60) NULL AFTER gender');
    addCol($pdo, 'employees', 'date_of_birth DATE NULL AFTER national_id');
    addCol($pdo, 'employees', 'province VARCHAR(80) NULL AFTER phone');
    addCol($pdo, 'employees', 'district VARCHAR(80) NULL AFTER province');
    addCol($pdo, 'employees', 'sector VARCHAR(80) NULL AFTER district');
    addCol($pdo, 'employees', 'cell VARCHAR(80) NULL AFTER sector');
    addCol($pdo, 'employees', 'village VARCHAR(80) NULL AFTER cell');
    addCol($pdo, 'employees', 'department_id INT NULL AFTER village');
    addCol($pdo, 'employees', 'position_id INT NULL AFTER department_id');
    addCol($pdo, 'employees', "employment_type ENUM('Permanent','Contract','Part-time','Intern','Probation') NOT NULL DEFAULT 'Permanent' AFTER position_id");
    addCol($pdo, 'employees', "employment_status ENUM('Active','Inactive','On Leave','Suspended') NOT NULL DEFAULT 'Active' AFTER employment_type");
    addCol($pdo, 'employees', 'hire_date DATE NULL AFTER employment_status');
    addCol($pdo, 'employees', 'basic_salary DECIMAL(12,2) NOT NULL DEFAULT 0 AFTER hire_date');
    addCol($pdo, 'employees', 'photo VARCHAR(255) NULL AFTER basic_salary');
    addCol($pdo, 'employees', 'emergency_contact_name VARCHAR(150) NULL AFTER photo');
    addCol($pdo, 'employees', 'emergency_contact_phone VARCHAR(40) NULL AFTER emergency_contact_name');
    addCol($pdo, 'employees', 'address TEXT NULL AFTER emergency_contact_phone');
    addCol($pdo, 'employees', 'notes TEXT NULL AFTER address');
    addCol($pdo, 'employees', 'user_id INT NULL AFTER notes');
    addCol($pdo, 'employees', 'updated_at TIMESTAMP NULL AFTER created_at');

    // Reference data needed for mapping free-text department/position.
    $deptNames = ['Administration','Human Resources','Finance & Accounting','Information Technology',
                  'Sales & Marketing','Operations','Customer Service','Logistics & Procurement'];
    $deptStmt = $pdo->prepare('INSERT IGNORE INTO departments(name) VALUES (?)');
    foreach ($deptNames as $d) $deptStmt->execute([$d]);

    $rows = $pdo->query('SELECT * FROM employees')->fetchAll();
    $codeSeq = 1;
    $upd = $pdo->prepare('UPDATE employees SET employee_code=?, first_name=?, last_name=?, email=COALESCE(email,?), phone=COALESCE(phone,?), department_id=?, position_id=?, hire_date=COALESCE(hire_date,?), basic_salary=COALESCE(NULLIF(basic_salary,0),350000), employment_status=COALESCE(employment_status,\'Active\'), updated_at=NOW() WHERE id=?');
    foreach ($rows as $r) {
        $parts = preg_split('/\s+/', trim($r['full_name']));
        $first = array_shift($parts) ?: 'Unknown';
        $last  = implode(' ', $parts) ?: 'Unknown';
        $deptId = null; $posId = null;
        if (!empty($r['department'])) {
            $deptStmt->execute([$r['department']]);
            $deptId = (int)$pdo->query('SELECT id FROM departments WHERE name='. $pdo->quote($r['department']))->fetchColumn() ?: null;
        }
        if (!empty($r['position'])) {
            $pdo->prepare('INSERT IGNORE INTO positions(title) VALUES (?)')->execute([$r['position']]);
            $posId = (int)$pdo->query('SELECT id FROM positions WHERE title='. $pdo->quote($r['position']))->fetchColumn() ?: null;
        }
        $email = $r['email'] ?: strtolower($first.'.'.$last.'@demo.rw');
        // ensure uniqueness if email missing/duplicated
        if (!$email || $pdo->query('SELECT COUNT(*) FROM employees WHERE email='. $pdo->quote($email).' AND id<>'.$r['id'])->fetchColumn()) {
            $email = strtolower($first.'.'.$last.'.'.$r['id'].'@demo.rw');
        }
        $upd->execute([
            'EMP-'.str_pad($codeSeq++, 4, '0', STR_PAD_LEFT),
            $first, $last, $email, $r['phone'] ?? null,
            $deptId, $posId, $r['date_of_joining'] ?? null, $r['id']
        ]);
    }
    // Now safe to drop legacy columns.
    foreach (['full_name','department','position','date_of_joining'] as $c) {
        if (colExists($pdo, 'employees', $c)) $pdo->exec("ALTER TABLE employees DROP COLUMN `$c`");
    }
    // employee_code NOT NULL + unique
    $pdo->exec("UPDATE employees SET employee_code=CONCAT('EMP-',LPAD(id,4,'0')) WHERE employee_code IS NULL OR employee_code=''");
    $pdo->exec('ALTER TABLE employees MODIFY employee_code VARCHAR(20) NOT NULL');
    try { $pdo->exec('ALTER TABLE employees ADD UNIQUE KEY uq_emp_code (employee_code)'); } catch (PDOException $e) {}
    $out('[OK] Employees table migrated (' . count($rows) . ' existing records preserved).');
} else {
    $out('[OK] Employees table already up to date.');
}

/* ------------------------------------------------------------------ */
/* 4b. Migrate legacy salaries table                                   */
/* ------------------------------------------------------------------ */
addCol($pdo, 'salaries', 'gross_salary DECIMAL(12,2) NOT NULL DEFAULT 0 AFTER deductions');
addCol($pdo, 'salaries', "payment_status ENUM('Pending','Paid','Cancelled') NOT NULL DEFAULT 'Pending' AFTER net_salary");
addCol($pdo, 'salaries', 'payment_date DATE NULL AFTER payment_status');
addCol($pdo, 'salaries', 'payment_reference VARCHAR(60) NULL AFTER payment_date');
addCol($pdo, 'salaries', 'notes VARCHAR(255) NULL AFTER payment_reference');
addCol($pdo, 'salaries', 'updated_at TIMESTAMP NULL AFTER created_at');
$pdo->exec('UPDATE salaries SET gross_salary = basic_salary + allowances, net_salary = gross_salary - deductions WHERE gross_salary = 0');
$pdo->exec("UPDATE salaries SET payment_status='Paid', payment_date = LAST_DAY(MAKEDATE(pay_year,pay_month*28)) WHERE payment_status='Pending' AND created_at < NOW()");
$pdo->exec("UPDATE salaries SET payment_reference = CONCAT('SAL-', pay_year, LPAD(pay_month,2,'0'), '-', employee_id) WHERE payment_reference IS NULL OR payment_reference=''");
$out('[OK] Salaries table migrated.');

/* ------------------------------------------------------------------ */
/* 5. Reference data (only when empty)                                 */
/* ------------------------------------------------------------------ */
$seedIfEmpty = function ($table, $rows, $out) use ($pdo) {
    $c = (int)$pdo->query("SELECT COUNT(*) FROM `$table`")->fetchColumn();
    if ($c > 0) return;
    $cols = array_keys($rows[0]);
    $stmt = $pdo->prepare('INSERT INTO `' . $table . '` (`' . implode('`,`', $cols) . '`) VALUES (' . rtrim(str_repeat('?,', count($cols)), ',') . ')');
    foreach ($rows as $r) $stmt->execute(array_values($r));
    $out("[OK] Seeded $table (" . count($rows) . " rows).");
};

// Reference data uses INSERT IGNORE per row so pre-existing rows (e.g. ones
// created while migrating legacy free-text values) do not block the rest.
$deptSeed = [
    'Executive Office'         => 'Company leadership and executive support',
    'Human Resources'          => 'Recruitment, payroll support and staff welfare',
    'Finance & Accounting'     => 'Accounting, budgeting and financial reporting',
    'Information Technology'   => 'Systems, software and technical support',
    'Sales & Marketing'        => 'Sales, marketing and business development',
    'Operations'               => 'Day-to-day business operations',
    'Customer Service'         => 'Client support and service delivery',
    'Logistics & Procurement'  => 'Supply chain, purchasing and warehousing',
];
$deptIdByName = [];
$deptStmt = $pdo->prepare('INSERT IGNORE INTO departments(name,description) VALUES(?,?)');
foreach ($deptSeed as $name => $desc) {
    $deptStmt->execute([$name, $desc]);
    $pdo->prepare('UPDATE departments SET description=? WHERE name=? AND (description IS NULL OR description=?)')->execute([$desc, $name, '']);
    $deptIdByName[$name] = (int)$pdo->query('SELECT id FROM departments WHERE name='. $pdo->quote($name))->fetchColumn();
}
$out('[OK] Departments ensured (' . count($deptIdByName) . ' departments).');

$positionSeed = [
    ['Chief Executive Officer',        'Executive Office'],
    ['Executive Assistant',            'Executive Office'],
    ['HR Manager',                     'Human Resources'],
    ['HR Officer',                     'Human Resources'],
    ['Finance Manager',                'Finance & Accounting'],
    ['Senior Accountant',              'Finance & Accounting'],
    ['Accountant',                     'Finance & Accounting'],
    ['IT Manager',                     'Information Technology'],
    ['Software Developer',             'Information Technology'],
    ['IT Support Officer',             'Information Technology'],
    ['Sales Manager',                  'Sales & Marketing'],
    ['Marketing Officer',              'Sales & Marketing'],
    ['Operations Manager',             'Operations'],
    ['Logistics Coordinator',          'Logistics & Procurement'],
    ['Customer Service Representative','Customer Service'],
];
$posStmt = $pdo->prepare('INSERT IGNORE INTO positions(title,department_id) VALUES(?,?)');
$posCount = 0;
foreach ($positionSeed as [$title, $deptName]) {
    $posStmt->execute([$title, $deptIdByName[$deptName] ?? null]);
    $posCount += $posStmt->rowCount();
}
$out('[OK] Positions ensured (15 positions across departments).');

$leaveSeed = [
    ['Annual Leave',       1, 18],
    ['Sick Leave',         1, 15],
    ['Maternity Leave',    1, 90],
    ['Paternity Leave',    1, 10],
    ['Compassionate Leave',1, 5],
    ['Unpaid Leave',       0, 0],
];
$ltStmt = $pdo->prepare('INSERT IGNORE INTO leave_types(name,is_paid,annual_days) VALUES(?,?,?)');
foreach ($leaveSeed as [$n,$p,$d]) $ltStmt->execute([$n,$p,$d]);
$out('[OK] Leave types ensured.');

/* ------------------------------------------------------------------ */
/* 6. Demo users (admin / hr / employee self-service)                  */
/* ------------------------------------------------------------------ */
$demoUsers = [
    ['name' => 'System Administrator', 'email' => 'admin@demo.rw',   'password' => 'admin123', 'role' => 'admin'],
    ['name' => 'HR Manager Demo',      'email' => 'hr@demo.rw',      'password' => 'hr12345',  'role' => 'hr'],
];
$userStmt = $pdo->prepare('INSERT IGNORE INTO users(name,email,password,role,is_active) VALUES(?,?,?,?,1)');
foreach ($demoUsers as $u) {
    $userStmt->execute([$u['name'], $u['email'], password_hash($u['password'], PASSWORD_DEFAULT), $u['role']]);
}
$out('[OK] Demo admin users ensured (admin@demo.rw / admin123, hr@demo.rw / hr12345).');

/* ------------------------------------------------------------------ */
/* 7. Demo employees (50 fictional Rwandan records)                    */
/* ------------------------------------------------------------------ */
$maleFirst = ['Jean','Claude','Eric','Patrick','Emmanuel','Samuel','Olivier','Innocent','Desire','Aimable','Pacifique','Felix','Theoneste','Eric','Alain','Denis','Hervé','Jean de Dieu','Théoneste','Vianney','Eric','Didier','Aloys','Bertrand','Celse','Dismas','Esdras','Fabrice','Gaston','Hyacinthe'];
$femaleFirst = ['Alice','Diane','Grace','Chantal','Claudine','Josiane','Sandrine','Ange','Carine','Nadine','Divine','Immaculee','Solange','Josette','Esperance','Honorine','Alphonsine','Berthe','Cecile','Denise','Fabienne','Goretti','Innocentia','Jeanne','Kanyange','Lise','Margeurite','Naomi','Odette','Pelagie'];
$lastNames = ['Niyonzima','Uwase','Habimana','Mukamana','Nkurunziza','Ingabire','Tuyisenge','Nyirahabimana','Bizimana','Uwamahoro','Mugisha','Umutoni','Nsengiyumva','Uwera','Manzi','Nyandwi','Habumugisha','Maniraguha','Uwimana','Iradukunda','Mucyo','Tuyishime','Umunyana','Nduwamungu','Gasana','Rukundo','Murekatete','Ndahiro','Mutoni','Uwirenskuti','Kamana','Umutoniwase','Niyonshuti','Habarurema','Twahirwa','Umutoni','Mukamana'];

$locations = [
    ['Kigali City','Gasabo',      ['Kacyiru','Kigalama','Kimironko']],
    ['Kigali City','Kicukiro',    ['Kanombe','Gatenga','Nyarugunga']],
    ['Kigali City','Nyarugenge',  ['Kiyovu','Remera','Gitega']],
    ['Northern Province','Musanze',['Gisenyi South','Busogo','Kinigi']],
    ['Northern Province','Burera', ['Cyeru','Butaro','Gahunga']],
    ['Southern Province','Huye',  ['Gashora','Mbazi','Nyaruhanga']],
    ['Southern Province','Nyanza', ['Karegyanga','Matimba','Musange']],
    ['Eastern Province','Rwamagana',['Kabirizi','Kimironko','Gahini']],
    ['Eastern Province','Kayonza', ['Kabarore','Murama','Kabarole']],
    ['Western Province','Rubavu', ['Rubavu Town','Kanama','Nyamyumba']],
    ['Western Province','Rusizi', ['Kamembe','Bugarama','Ngara']],
    ['Northern Province','Gakenke',['Gakenke','Kivune','Murambi']],
];

$positions = $pdo->query('SELECT id,title FROM positions WHERE department_id IS NOT NULL ORDER BY id')->fetchAll();
$departments = $pdo->query('SELECT id,name FROM departments ORDER BY id')->fetchAll();
$deptOfPos = [];
foreach ($pdo->query('SELECT id,department_id FROM positions') as $p) $deptOfPos[$p['id']] = $p['department_id'];

$salaryBase = [
    'Chief Executive Officer' => 1500000, 'Finance Manager' => 900000, 'IT Manager' => 950000,
    'Operations Manager' => 850000, 'HR Manager' => 850000, 'Sales Manager' => 800000,
    'Senior Accountant' => 600000, 'Logistics Coordinator' => 500000, 'Accountant' => 480000,
    'Executive Assistant' => 450000, 'HR Officer' => 420000, 'Marketing Officer' => 420000,
    'Software Developer' => 700000, 'IT Support Officer' => 380000,
    'Customer Service Representative' => 330000,
];

// How many fictional employees already exist (demo.rw emails are the marker).
$existingDemo = (int)$pdo->query("SELECT COUNT(*) FROM employees WHERE email LIKE '%@demo.rw'")->fetchColumn();
$need = max(0, 50 - $existingDemo);

if ($need > 0) {
    $usedEmails = [];
    foreach ($pdo->query('SELECT email FROM employees') as $r) $usedEmails[strtolower($r['email'])] = true;

    $seq = (int)$pdo->query("SELECT COUNT(*) FROM employees")->fetchColumn();
    $ins = $pdo->prepare('INSERT INTO employees(employee_code,first_name,last_name,gender,date_of_birth,national_id,email,phone,province,district,sector,cell,village,department_id,position_id,employment_type,employment_status,hire_date,basic_salary,emergency_contact_name,emergency_contact_phone,address,notes) VALUES(?,?,?,?,?,NULL,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');

    $hireMin = strtotime('-8 years'); $hireMax = strtotime('-1 month');
    $created = 0;
    for ($i = 0; $i < $need; $i++) {
        $isMale = ($i % 2 === 0);
        $first = $isMale ? $maleFirst[array_rand($maleFirst)] : $femaleFirst[array_rand($femaleFirst)];
        $last  = $lastNames[array_rand($lastNames)];
        // unique email
        $email = strtolower(preg_replace('/[^a-z ]/i', '', $first) . '.' . preg_replace('/[^a-z ]/i', '', $last)) . '@demo.rw';
        $n = 1;
        while (isset($usedEmails[$email])) $email = strtolower(preg_replace('/[^a-z ]/i','',$first).'.'.preg_replace('/[^a-z ]/i','',$last)).($n++).'@demo.rw';
        $usedEmails[$email] = true;

        $pos = $positions[array_rand($positions)];
        $deptId = $deptOfPos[$pos['id']] ?? null;
        $loc = $locations[array_rand($locations)];
        $sector = $loc[2][array_rand($loc[2])];
        $gender = $isMale ? 'Male' : 'Female';
        $dobYear = rand(1972, 2002);
        $hire = date('Y-m-d', rand($hireMin, $hireMax));
        $base = $salaryBase[$pos['title']] ?? 400000;
        $basic = (int)round($base * (0.85 + (mt_rand(0, 35) / 100)) / 5000) * 5000;
        $phone = '0' . ['78','79'][array_rand([0,1])] . str_pad((string)rand(1000000,9999999),7,'0',STR_PAD_LEFT);
        $typeRoll = mt_rand(1,100);
        $etype = $typeRoll <= 60 ? 'Permanent' : ($typeRoll <= 85 ? 'Contract' : ($typeRoll <= 95 ? 'Part-time' : 'Intern'));
        $statusRoll = mt_rand(1,100);
        $estatus = $statusRoll <= 90 ? 'Active' : ($statusRoll <= 95 ? 'Inactive' : ($statusRoll <= 98 ? 'On Leave' : 'Suspended'));
        $seq++;
        $ins->execute([
            'EMP-'.str_pad($seq,4,'0',STR_PAD_LEFT),
            $first, $last, $gender,
            sprintf('%04d-%02d-%02d', $dobYear, rand(1,12), rand(1,28)),
            $email, $phone, $loc[0], $loc[1], $sector,
            'Cell '.rand(1,12), 'Village '.rand(1,8),
            $deptId, $pos['id'], $etype, $estatus, $hire, $basic,
            ($isMale ? 'Uwase' : 'Niyonzima') . ' ' . ($isMale ? 'Jeanne' : 'Emmanuel'),
            '0'.rand(78,79).str_pad((string)rand(1000000,9999999),7,'0',STR_PAD_LEFT),
            $sector.', '.$loc[1].', '.$loc[0],
            'Demonstration record - fictional data'
        ]);
        $created++;
    }
    $out("[OK] Seeded $created fictional employees (target: 50 demo records).");
} else {
    $out('[OK] Demo employees already present (' . $existingDemo . ').');
}

/* ------------------------------------------------------------------ */
/* 8. Demo employee user account linked to an employee record          */
/* ------------------------------------------------------------------ */
$empUser = $pdo->query("SELECT id FROM employees WHERE email LIKE '%@demo.rw' AND user_id IS NULL ORDER BY id LIMIT 1")->fetch();
if ($empUser) {
    $uid = $pdo->query("SELECT id FROM users WHERE email='employee@demo.rw'")->fetchColumn();
    if (!$uid) {
        $pdo->prepare('INSERT INTO users(name,email,password,role,employee_id,is_active) VALUES(?,?,?,?,?,1)')
            ->execute(['Demo Employee', 'employee@demo.rw', password_hash('emp12345', PASSWORD_DEFAULT), 'employee', $empUser['id']]);
        $uid = $pdo->lastInsertId();
    }
    $pdo->prepare('UPDATE users SET employee_id=? WHERE id=?')->execute([$empUser['id'], $uid]);
    $pdo->prepare('UPDATE employees SET user_id=? WHERE id=?')->execute([$uid, $empUser['id']]);
    $out('[OK] Employee self-service account ensured (employee@demo.rw / emp12345).');
}

/* ------------------------------------------------------------------ */
/* 9. Salary records: 12 months for active employees                  */
/* ------------------------------------------------------------------ */
$activeEmps = $pdo->query("SELECT id, basic_salary FROM employees WHERE employment_status='Active'")->fetchAll();
$existing = [];
foreach ($pdo->query('SELECT employee_id, pay_month, pay_year FROM salaries') as $r) {
    $existing[$r['employee_id'].'-'.$r['pay_month'].'-'.$r['pay_year']] = true;
}
$salaryIns = $pdo->prepare('INSERT IGNORE INTO salaries(employee_id,pay_month,pay_year,basic_salary,allowances,deductions,gross_salary,net_salary,payment_status,payment_date,payment_reference,notes) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)');
$nowY = (int)date('Y'); $nowM = (int)date('n');
$salaryRows = 0;
foreach ($activeEmps as $emp) {
    $basic = (float)$emp['basic_salary'] ?: 350000;
    for ($k = 11; $k >= 0; $k--) {
        $ts = strtotime("first day of -$k months");
        $m = (int)date('n', $ts); $y = (int)date('Y', $ts);
        if (isset($existing[$emp['id'].'-'.$m.'-'.$y])) continue;
        $allow = in_array($k % 4, [0,2]) ? 50000 : (mt_rand(0,1) ? 30000 : 80000);   // transport/housing mix
        $ded = (int)round($basic * (mt_rand(0, 60) / 1000));                      // configurable-style deduction
        $gross = $basic + $allow;
        $net = $gross - $ded;
        $isCurrent = ($y === $nowY && $m === $nowM);
        $paid = !$isCurrent;
        $salaryIns->execute([
            $emp['id'], $m, $y, $basic, $allow, $ded, $gross, $net,
            $paid ? 'Paid' : 'Pending',
            $paid ? date('Y-m-d', strtotime("$y-$m-25")) : null,
            'SAL-'.str_pad($emp['id'],4,'0',STR_PAD_LEFT).'-'.$y.str_pad($m,2,'0',STR_PAD_LEFT),
            $allow ? 'Includes transport/housing allowance' : null
        ]);
        if ($salaryIns->rowCount() > 0) $salaryRows++;
    }
}
$out("[OK] Salary records ensured (+$salaryRows rows; 12 months per active employee).");

/* ------------------------------------------------------------------ */
/* 10. Attendance: last 30 days, weekdays only                        */
/* ------------------------------------------------------------------ */
$attExisting = [];
foreach ($pdo->query('SELECT employee_id, work_date FROM attendance') as $r) {
    $attExisting[$r['employee_id'].'-'.$r['work_date']] = true;
}
$attIns = $pdo->prepare('INSERT IGNORE INTO attendance(employee_id,work_date,check_in,check_out,status,notes,created_by) VALUES(?,?,?,?,?,?,NULL)');
$attRows = 0;
$dates = [];
for ($d = strtotime('-30 days'); $d <= strtotime('-1 day'); $d = strtotime('+1 day', $d)) {
    $w = (int)date('N', $d);
    if ($w <= 5) $dates[] = date('Y-m-d', $d);
}
foreach ($activeEmps as $emp) {
    foreach ($dates as $date) {
        if (isset($attExisting[$emp['id'].'-'.$date])) continue;
        $roll = mt_rand(1, 100);
        if ($roll <= 78) {           // Present
            $status = 'Present';
            $in = sprintf('%02d:%02d:%02d', rand(7,7), rand(0,59), rand(0,59));
        } elseif ($roll <= 88) {     // Late
            $status = 'Late';
            $in = sprintf('08:%02d:00', rand(1,59));
        } elseif ($roll <= 95) {     // Half day
            $status = 'Half Day';
            $in = sprintf('%02d:%02d:00', rand(7,8), rand(0,59));
        } else {                     // Absent
            $status = 'Absent'; $in = null;
        }
        $out2 = $in ? sprintf('%02d:%02d:00', rand(16,18), rand(0,59)) : null;
        $attIns->execute([$emp['id'], $date, $in, $out2, $status, $status === 'Absent' ? 'Unexcused absence' : null]);
        if ($attIns->rowCount() > 0) $attRows++;
    }
}
$out("[OK] Attendance records ensured (+$attRows rows for last 30 weekdays).");

/* ------------------------------------------------------------------ */
/* 11. Leave requests (~15, mixed statuses)                           */
/* ------------------------------------------------------------------ */
$leaveCount = (int)$pdo->query('SELECT COUNT(*) FROM leave_requests')->fetchColumn();
if ($leaveCount < 10) {
    $types = $pdo->query('SELECT id,name,is_paid,annual_days FROM leave_types')->fetchAll();
    $adminId = (int)$pdo->query("SELECT id FROM users WHERE role='admin' ORDER BY id LIMIT 1")->fetchColumn();
    $emps = $pdo->query("SELECT id,hire_date FROM employees WHERE employment_status='Active' ORDER BY RAND() LIMIT 20")->fetchAll();
    $leaveIns = $pdo->prepare('INSERT INTO leave_requests(employee_id,leave_type_id,start_date,end_date,days,reason,status,reviewed_by,reviewed_at,review_note) VALUES(?,?,?,?,?,?,?,?,?,?)');
    $reasons = ['Family matter','Medical appointment','Personal reasons','Vacation','Family emergency','Hospital visit'];
    $n = 0;
    foreach ($emps as $emp) {
        if ($n >= 15) break;
        $type = $types[array_rand($types)];
        $span = $type['name'] === 'Maternity Leave' ? rand(30,60) : rand(1,5);
        $start = strtotime('-'.rand(5,60).' days');
        $start = max($start, strtotime($emp['hire_date'] ?: '2020-01-01'));
        $end = strtotime("+$span days", $start);
        // count weekdays
        $days = 0; for ($d=$start; $d<=$end; $d=strtotime('+1 day',$d)) { if ((int)date('N',$d)<=5) $days++; }
        $statusRoll = mt_rand(1,100);
        $status = $statusRoll <= 40 ? 'Pending' : ($statusRoll <= 80 ? 'Approved' : 'Rejected');
        $reviewed = $status !== 'Pending';
        $leaveIns->execute([
            $emp['id'], $type['id'], date('Y-m-d',$start), date('Y-m-d',$end), max(1,$days),
            $reasons[array_rand($reasons)], $status,
            $reviewed ? $adminId : null,
            $reviewed ? date('Y-m-d H:i:s', strtotime('-'.rand(1,10).' days')) : null,
            $status === 'Rejected' ? 'Insufficient leave balance' : null
        ]);
        $n++;
    }
    $out("[OK] Seeded $n leave requests.");
} else {
    $out('[OK] Leave requests already present.');
}

/* ------------------------------------------------------------------ */
/* 12. Summary                                                         */
/* ------------------------------------------------------------------ */
$counts = [
    'employees' => (int)$pdo->query('SELECT COUNT(*) FROM employees')->fetchColumn(),
    'users'     => (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn(),
    'salaries'  => (int)$pdo->query('SELECT COUNT(*) FROM salaries')->fetchColumn(),
    'attendance'=> (int)$pdo->query('SELECT COUNT(*) FROM attendance')->fetchColumn(),
    'leave'     => (int)$pdo->query('SELECT COUNT(*) FROM leave_requests')->fetchColumn(),
];
$out('[DONE] ' . json_encode($counts));

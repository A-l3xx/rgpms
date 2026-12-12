<?php
/**
 * RG PMS - Project controls
 * Programme, cashflow/commercial dashboard, meetings, activity schedule,
 * material tracking and issue/decision management.
 */
require_once __DIR__ . '/../includes/layout.php';
require_role('admin');
$user = current_user();
$pdo = db();
$id = (int)($_GET['id'] ?? 0);

$stmt = $pdo->prepare('SELECT p.*, c.company_name, c.contact_person, c.email AS client_email, u.full_name AS pm_name
                       FROM projects p JOIN clients c ON c.id=p.client_id
                       LEFT JOIN users u ON u.id=p.project_manager_id WHERE p.id=?');
$stmt->execute([$id]);
$project = $stmt->fetch();
if (!$project) { flash_set('danger','Project not found.'); redirect('admin/projects.php'); }

$tab = $_GET['tab'] ?? 'dashboard';
$validTabs = ['dashboard','meetings','programme','costs','cashflow','activities','materials','issues'];
if (!in_array($tab, $validTabs, true)) $tab='dashboard';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';

    if ($action === 'add_meeting') {
        $pdo->prepare('INSERT INTO project_meetings (project_id, meeting_date, meeting_type, attendees, agenda, minutes, client_present, client_action_required, created_by)
                       VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$id, $_POST['meeting_date'] ?: date('Y-m-d H:i:s'), trim($_POST['meeting_type'] ?: 'Progress meeting'),
                trim($_POST['attendees'] ?? ''), trim($_POST['agenda'] ?? ''), trim($_POST['minutes'] ?? ''),
                isset($_POST['client_present']) ? 1 : 0, trim($_POST['client_action_required'] ?? ''), $user['id']]);
        notify_client_of_project($id, 'New project meeting minutes', 'Minutes from the latest progress meeting for "' . $project['name'] . '" are available.', 'client/project_controls.php?id='.$id.'&tab=meetings');
        flash_set('success','Meeting minutes recorded and client notified.');
        redirect('admin/project_controls.php?id='.$id.'&tab=meetings');

    } elseif ($action === 'delete_programme') {
        $programmeId = (int)($_POST['programme_id'] ?? 0);
        if ($programmeId <= 0) {
            flash_set('danger', 'Select a valid programme activity to delete.');
            redirect('admin/project_controls.php?id='.$id.'&tab=programme');
        }
        try {
            $delete = $pdo->prepare('DELETE FROM project_programme WHERE id = ? AND project_id = ?');
            $delete->execute([$programmeId, $id]);
            if ($delete->rowCount() > 0) {
                flash_set('success', 'Programme activity deleted successfully.');
            } else {
                flash_set('warning', 'Programme activity was not found in this project.');
            }
        } catch (PDOException $e) {
            error_log('RG PMS programme delete failed: ' . $e->getMessage());
            flash_set('danger', 'Unable to delete programme activity. Please check the server error log.');
        }
        redirect('admin/project_controls.php?id='.$id.'&tab=programme');

    } elseif ($action === 'add_programme' || $action === 'update_programme') {
        $isEdit = $action === 'update_programme';
        $activityId = (int)($_POST['programme_id'] ?? 0);
        if ($isEdit) {
            $check = $pdo->prepare('SELECT id FROM project_programme WHERE id = ? AND project_id = ?');
            $check->execute([$activityId, $id]);
            if (!$check->fetchColumn()) {
                flash_set('danger', 'Programme activity not found in this project.');
                redirect('admin/project_controls.php?id='.$id.'&tab=programme');
            }
        }
        $activity = trim((string)($_POST['activity'] ?? ''));
        $dates = [];
        foreach (['actual_start', 'actual_finish'] as $field) {
            $value = trim((string)($_POST[$field] ?? ''));
            if ($value !== '') {
                $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
                if (!$parsed || $parsed->format('Y-m-d') !== $value) {
                    flash_set('danger', 'Enter a valid actual date.');
                    redirect('admin/project_controls.php?id='.$id.'&tab=programme');
                }
            }
            $dates[$field] = $value === '' ? null : $value;
        }
        $rawProgress = trim((string)($_POST['percent_complete'] ?? '0'));
        $status = (string)($_POST['status'] ?? 'not_started');
        $error = null;
        if ($activity === '' || strlen($activity) > 180) $error = 'Enter an activity name (maximum 180 characters).';
        elseif ($dates['actual_finish'] && !$dates['actual_start']) $error = 'Actual start is required when actual finish is entered.';
        elseif ($dates['actual_start'] && $dates['actual_finish'] && $dates['actual_finish'] < $dates['actual_start']) $error = 'Actual finish cannot be earlier than actual start.';
        elseif (!is_numeric($rawProgress) || (float)$rawProgress < 0 || (float)$rawProgress > 100) $error = 'Progress must be between 0 and 100 percent.';
        elseif (!in_array($status, ['not_started','in_progress','complete','delayed'], true)) $error = 'Invalid activity status.';
        elseif ($status === 'not_started' && (float)$rawProgress > 0) $error = 'An activity with progress above 0% cannot be Not started.';
        elseif ($status === 'complete' && (float)$rawProgress != 100) $error = 'A completed activity must have 100% progress.';
        elseif ($status === 'complete' && (!$dates['actual_start'] || !$dates['actual_finish'])) $error = 'Enter actual start and finish dates for a completed activity.';
        elseif ($status !== 'complete' && (float)$rawProgress == 100) $error = 'Set status to Complete when progress is 100%.';
        if ($error !== null) {
            flash_set('danger', $error);
            redirect('admin/project_controls.php?id='.$id.'&tab=programme'.($isEdit?'&edit_programme='.$activityId:''));
        }
        try {
            if ($isEdit) {
                // Preserve historical baseline and forecast fields in existing records.
                $pdo->prepare('UPDATE project_programme SET activity=?, actual_start=?, actual_finish=?, percent_complete=?, status=?, notes=? WHERE id=? AND project_id=?')
                    ->execute([$activity, $dates['actual_start'], $dates['actual_finish'], (float)$rawProgress, $status, trim((string)($_POST['notes'] ?? '')), $activityId, $id]);
            } else {
                $pdo->prepare('INSERT INTO project_programme (project_id, activity, actual_start, actual_finish, percent_complete, status, notes) VALUES (?, ?, ?, ?, ?, ?, ?)')
                    ->execute([$id, $activity, $dates['actual_start'], $dates['actual_finish'], (float)$rawProgress, $status, trim((string)($_POST['notes'] ?? ''))]);
            }
        } catch (PDOException $e) {
            error_log('RG PMS programme save failed: '.$e->getMessage());
            flash_set('danger', 'Could not save programme activity. Please contact the site administrator.');
            redirect('admin/project_controls.php?id='.$id.'&tab=programme');
        }
        notify_client_of_project($id, 'Project programme updated', 'The programme for "' . $project['name'] . '" has been updated.', 'client/project_controls.php?id='.$id.'&tab=programme');
        flash_set('success', $isEdit ? 'Programme activity updated.' : 'Programme activity added.');
        redirect('admin/project_controls.php?id='.$id.'&tab=programme');

    } elseif ($action === 'update_cost' || $action === 'delete_cost') {
        $costId = (int)($_POST['cost_id'] ?? 0);
        if ($costId <= 0) {
            flash_set('danger', 'Invalid cost report entry.');
            redirect('admin/project_controls.php?id='.$id.'&tab=costs');
        }
        $check = $pdo->prepare('SELECT id FROM project_costs WHERE id=? AND project_id=?');
        $check->execute([$costId, $id]);
        if (!$check->fetchColumn()) {
            flash_set('danger', 'Cost report entry not found for this project.');
            redirect('admin/project_controls.php?id='.$id.'&tab=costs');
        }
        if ($action === 'delete_cost') {
            try {
                $del = $pdo->prepare('DELETE FROM project_costs WHERE id=? AND project_id=?');
                $del->execute([$costId, $id]);
                flash_set('success', 'Cost report entry deleted.');
            } catch (PDOException $e) {
                error_log('RG PMS cost deletion failed: '.$e->getMessage());
                flash_set('danger', 'Unable to delete cost entry. Check server error logs.');
            }
        } else {
            $costDate = trim((string)($_POST['cost_date'] ?? ''));
            $d = DateTimeImmutable::createFromFormat('!Y-m-d', $costDate);
            $category = trim((string)($_POST['category'] ?? ''));
            $rawCommitted = trim((string)($_POST['committed_amount'] ?? ''));
            $rawActual = trim((string)($_POST['actual_amount'] ?? ''));
            $costError = null;
            if (!$d || $d->format('Y-m-d') !== $costDate) $costError = 'Enter a valid cost date.';
            elseif ($category === '' || mb_strlen($category) > 120) $costError = 'Enter a cost category (up to 120 characters).';
            elseif (!is_numeric($rawCommitted) || !is_finite((float)$rawCommitted) || (float)$rawCommitted < 0) $costError = 'Enter a valid committed cost.';
            elseif (!is_numeric($rawActual) || !is_finite((float)$rawActual) || (float)$rawActual < 0) $costError = 'Enter a valid actual cost.';
            if ($costError !== null) {
                flash_set('danger', $costError);
                redirect('admin/project_controls.php?id='.$id.'&tab=costs');
            }
            try {
                $pdo->prepare('UPDATE project_costs SET cost_date=?, category=?, description=?, supplier=?, reference_no=?, committed_amount=?, actual_amount=? WHERE id=? AND project_id=?')
                    ->execute([$costDate, $category, trim((string)($_POST['description'] ?? '')), trim((string)($_POST['supplier'] ?? '')), trim((string)($_POST['reference_no'] ?? '')), (float)$rawCommitted, (float)$rawActual, $costId, $id]);
                flash_set('success', 'Cost report entry updated.');
            } catch (PDOException $e) {
                error_log('RG PMS cost update failed: '.$e->getMessage());
                flash_set('danger', 'Unable to update cost entry. Check server error logs.');
            }
        }
        redirect('admin/project_controls.php?id='.$id.'&tab=costs');

    } elseif ($action === 'add_cost') {
        $pdo->prepare('INSERT INTO project_costs (project_id, cost_date, category, description, supplier, reference_no, committed_amount, actual_amount, created_by)
                       VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$id, $_POST['cost_date'] ?: date('Y-m-d'), trim($_POST['category']), trim($_POST['description'] ?? ''),
                trim($_POST['supplier'] ?? ''), trim($_POST['reference_no'] ?? ''), (float)($_POST['committed_amount'] ?? 0),
                (float)($_POST['actual_amount'] ?? 0), $user['id']]);
        flash_set('success','Cost report entry added.');
        redirect('admin/project_controls.php?id='.$id.'&tab=costs');

    } elseif ($action === 'add_cashflow') {
        $month = ($_POST['period_month'] ?? date('Y-m')) . '-01';
        $pdo->prepare('INSERT INTO project_cashflow (project_id, period_month, planned_expenditure, actual_expenditure, notes, created_by)
                       VALUES (?, ?, ?, ?, ?, ?)
                       ON DUPLICATE KEY UPDATE planned_expenditure=VALUES(planned_expenditure), actual_expenditure=VALUES(actual_expenditure), notes=VALUES(notes), created_by=VALUES(created_by)')
            ->execute([$id, $month, (float)($_POST['planned_expenditure'] ?? 0), (float)($_POST['actual_expenditure'] ?? 0), trim($_POST['notes'] ?? ''), $user['id']]);
        flash_set('success','Cashflow month saved.');
        redirect('admin/project_controls.php?id='.$id.'&tab=cashflow');

    } elseif (in_array($action, ['add_activity', 'edit_activity', 'delete_activity'], true)) {
        $activityId = (int)($_POST['activity_id'] ?? 0);
        if ($action === 'delete_activity') {
            $del = $pdo->prepare('DELETE FROM activity_schedules WHERE id=? AND project_id=?');
            $del->execute([$activityId, $id]);
            flash_set($del->rowCount() ? 'success' : 'warning', $del->rowCount() ? 'Activity removed.' : 'Activity not found.');
        } else {
            $activity = trim($_POST['activity'] ?? '');
            $planned = trim($_POST['planned_date'] ?? '');
            $actual = trim($_POST['actual_date'] ?? '');
            $status = $_POST['status'] ?? 'planned';
            $validStatuses = ['planned','in_progress','complete','delayed'];
            $validDate = static function ($value) {
                if ($value === '') return true;
                $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
                return $date && $date->format('Y-m-d') === $value;
            };
            if ($activity === '' || mb_strlen($activity) > 180 || !in_array($status, $validStatuses, true) || !$validDate($planned) || !$validDate($actual) || ($actual !== '' && $planned !== '' && $actual < $planned) || ($status === 'complete' && $actual === '')) {
                flash_set('danger', 'Check activity name, status and dates. Completed activities require an actual date; actual date cannot precede planned date.');
                redirect('admin/project_controls.php?id='.$id.'&tab=activities');
            }
            if ($action === 'edit_activity') {
                $stmt = $pdo->prepare('UPDATE activity_schedules SET activity=?, planned_date=?, actual_date=?, status=?, notes=? WHERE id=? AND project_id=?');
                $stmt->execute([$activity, $planned ?: null, $actual ?: null, $status, trim($_POST['notes'] ?? ''), $activityId, $id]);
                flash_set('success', 'Activity updated.');
            } else {
                $stmt = $pdo->prepare('INSERT INTO activity_schedules (project_id, activity, planned_date, actual_date, status, notes) VALUES (?, ?, ?, ?, ?, ?)');
                $stmt->execute([$id, $activity, $planned ?: null, $actual ?: null, $status, trim($_POST['notes'] ?? '')]);
                flash_set('success', 'Activity schedule entry added.');
            }
        }
        redirect('admin/project_controls.php?id='.$id.'&tab=activities');

    } elseif ($action === 'add_material_tracking') {
        $materialId = (int)($_POST['material_id'] ?? 0);
        $validMaterial = $pdo->prepare('SELECT id FROM materials WHERE id=?');
        $validMaterial->execute([$materialId]);
        $quantities = [];
        $error = null;
        foreach (['required_qty','ordered_qty','delivered_qty','used_qty'] as $field) {
            $raw = trim((string)($_POST[$field] ?? '0'));
            if ($raw === '' || !is_numeric($raw) || !is_finite((float)$raw) || (float)$raw < 0 || (float)$raw > 9999999999) {
                $error = 'Enter a valid non-negative number for '.str_replace('_qty','',$field).'.';
                break;
            }
            $quantities[$field] = round((float)$raw, 2);
        }
        $date = trim((string)($_POST['expected_delivery'] ?? ''));
        $status = (string)($_POST['status'] ?? 'planned');
        if (!$validMaterial->fetchColumn()) $error = 'Select a valid material from the list.';
        elseif (!$error && $quantities['delivered_qty'] > $quantities['ordered_qty']) $error = 'Delivered quantity cannot exceed ordered quantity.';
        elseif (!$error && $quantities['used_qty'] > $quantities['delivered_qty']) $error = 'Used quantity cannot exceed delivered quantity.';
        elseif ($date !== '') {
            $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
            if (!$parsed || $parsed->format('Y-m-d') !== $date) $error = 'Enter a valid expected delivery date.';
        }
        if (!in_array($status, ['planned','ordered','part_delivered','delivered','shortage'], true)) $error = 'Select a valid material status.';
        if ($error !== null) {
            flash_set('danger', $error);
            redirect('admin/project_controls.php?id='.$id.'&tab=materials');
        }
        // Shortage is still required minus delivered, never a separately typed value.
        $shortage = max(0, round($quantities['required_qty'] - $quantities['delivered_qty'], 2));
        try {
            $existing = $pdo->prepare('SELECT id FROM material_tracking WHERE project_id=? AND material_id=? ORDER BY id DESC LIMIT 1');
            $existing->execute([$id, $materialId]);
            $existingId = $existing->fetchColumn();
            $params = [$quantities['required_qty'], $quantities['ordered_qty'], $quantities['delivered_qty'], $quantities['used_qty'], $shortage, $date === '' ? null : $date, $status, trim((string)($_POST['notes'] ?? '')), $user['id']];
            if ($existingId) {
                $pdo->prepare('UPDATE material_tracking SET required_qty=?, ordered_qty=?, delivered_qty=?, used_qty=?, shortage_qty=?, expected_delivery=?, status=?, notes=?, updated_by=? WHERE id=? AND project_id=?')
                    ->execute(array_merge($params, [(int)$existingId, $id]));
                $message = 'Material tracking entry updated.';
            } else {
                $pdo->prepare('INSERT INTO material_tracking (required_qty, ordered_qty, delivered_qty, used_qty, shortage_qty, expected_delivery, status, notes, updated_by, project_id, material_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                    ->execute(array_merge($params, [$id, $materialId]));
                $message = 'Material tracking entry added.';
            }
        } catch (PDOException $e) {
            error_log('RG PMS material tracking save failed: '.$e->getMessage());
            flash_set('danger', 'Material tracking could not be saved. Please contact the site administrator to check the database table and error log.');
            redirect('admin/project_controls.php?id='.$id.'&tab=materials');
        }
        flash_set('success', $message);
        redirect('admin/project_controls.php?id='.$id.'&tab=materials');

    } elseif ($action === 'update_issue') {
        $issueId = filter_var($_POST['issue_id'] ?? null, FILTER_VALIDATE_INT);
        $newStatus = trim((string)($_POST['issue_status'] ?? ''));
        $resolution = trim((string)($_POST['resolution_note'] ?? ''));
        $allowed = ['open', 'under_review', 'escalated', 'mitigated', 'closed'];
        if (!$issueId || !in_array($newStatus, $allowed, true)) {
            flash_set('danger', 'Invalid issue or status.');
            redirect('admin/project_controls.php?id='.$id.'&tab=issues');
        }
        if (in_array($newStatus, ['mitigated', 'closed'], true) && $resolution === '') {
            flash_set('danger', 'Enter the corrective action and verification before resolving an issue.');
            redirect('admin/project_controls.php?id='.$id.'&tab=issues');
        }
        $check = $pdo->prepare('SELECT id, status, mitigation FROM project_issues WHERE id = ? AND project_id = ?');
        $check->execute([$issueId, $id]);
        $existing = $check->fetch(PDO::FETCH_ASSOC);
        if (!$existing) {
            flash_set('danger', 'Issue not found in this project.');
            redirect('admin/project_controls.php?id='.$id.'&tab=issues');
        }
        $history = trim((string)($existing['mitigation'] ?? ''));
        if ($resolution !== '') {
            $entry = '[' . date('Y-m-d H:i') . ' | ' . ($user['full_name'] ?? 'Admin') . ' | ' . str_replace('_', ' ', $newStatus) . '] ' . $resolution;
            $history = $history === '' ? $entry : $history . "\n\n" . $entry;
        }
        $update = $pdo->prepare('UPDATE project_issues SET status = ?, mitigation = ? WHERE id = ? AND project_id = ?');
        $update->execute([$newStatus, $history, $issueId, $id]);
        flash_set('success', 'Issue status updated.');
        redirect('admin/project_controls.php?id='.$id.'&tab=issues');

    } elseif ($action === 'add_issue') {
        $pdo->prepare('INSERT INTO project_issues (project_id, reported_by, issue_type, severity, title, description, impact_programme_days, impact_cost, status, mitigation, escalated_to_client, client_decision)
                       VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$id, $user['id'], $_POST['issue_type'] ?? 'other', $_POST['severity'] ?? 'medium', trim($_POST['title']),
                trim($_POST['description'] ?? ''), (int)($_POST['impact_programme_days'] ?? 0), (float)($_POST['impact_cost'] ?? 0),
                $_POST['status'] ?? 'open', trim($_POST['mitigation'] ?? ''), isset($_POST['escalated_to_client']) ? 1 : 0, trim($_POST['client_decision'] ?? '')]);
        if (!empty($_POST['escalated_to_client'])) {
            notify_client_of_project($id, 'Urgent project issue requires attention', 'An issue has been escalated for your decision on "' . $project['name'] . '".', 'client/project_controls.php?id='.$id.'&tab=issues');
        }
        flash_set('success','Project issue recorded.');
        redirect('admin/project_controls.php?id='.$id.'&tab=issues');
    }
}

$meetings = $pdo->prepare('SELECT pm.*, u.full_name AS author FROM project_meetings pm LEFT JOIN users u ON u.id=pm.created_by WHERE pm.project_id=? ORDER BY pm.meeting_date DESC');
$meetings->execute([$id]); $meetingList=$meetings->fetchAll();

$programme = $pdo->prepare('SELECT * FROM project_programme WHERE project_id=? ORDER BY COALESCE(baseline_start, forecast_start), id');
$programme->execute([$id]); $programmeList=$programme->fetchAll();

$costs = $pdo->prepare('SELECT pc.*, u.full_name AS author FROM project_costs pc LEFT JOIN users u ON u.id=pc.created_by WHERE pc.project_id=? ORDER BY pc.cost_date DESC, pc.id DESC');
$costs->execute([$id]); $costList=$costs->fetchAll();
$committedTotal=array_sum(array_map(fn($r)=>(float)$r['committed_amount'],$costList));
$actualCostTotal=array_sum(array_map(fn($r)=>(float)$r['actual_amount'],$costList));

$cashflow = $pdo->prepare('SELECT * FROM project_cashflow WHERE project_id=? ORDER BY period_month');
$cashflow->execute([$id]); $cashList=$cashflow->fetchAll();
$plannedTotal=array_sum(array_map(fn($r)=>(float)$r['planned_expenditure'],$cashList));
$actualCashTotal=array_sum(array_map(fn($r)=>(float)$r['actual_expenditure'],$cashList));
$burnRatio=$plannedTotal>0 ? ($actualCashTotal/$plannedTotal)*100 : 0;

$activities = $pdo->prepare('SELECT * FROM activity_schedules WHERE project_id=? ORDER BY COALESCE(planned_date, actual_date), id');
$activities->execute([$id]); $activityList=$activities->fetchAll();

$materials = $pdo->query('SELECT * FROM materials ORDER BY name')->fetchAll();
$mt = $pdo->prepare('SELECT mt.*, m.name AS material_name, m.unit FROM material_tracking mt JOIN materials m ON m.id=mt.material_id WHERE mt.project_id=? ORDER BY mt.updated_at DESC');
$mt->execute([$id]); $materialList=$mt->fetchAll();

$issues = $pdo->prepare('SELECT pi.*, u.full_name AS reporter FROM project_issues pi LEFT JOIN users u ON u.id=pi.reported_by WHERE pi.project_id=? ORDER BY pi.created_at DESC');
$issues->execute([$id]); $issueList=$issues->fetchAll();
$openIssues=count(array_filter($issueList,fn($x)=>!in_array($x['status'],['closed','mitigated'],true)));

$invoices=$pdo->prepare('SELECT * FROM invoices WHERE project_id=?');
$invoices->execute([$id]); $invoiceList=$invoices->fetchAll();
$invoicedTotal=array_sum(array_map(fn($i)=>(float)$i['amount'],$invoiceList));
$paidTotal=array_sum(array_map(fn($i)=>(float)$i['amount'],array_filter($invoiceList,fn($i)=>$i['status']==='paid')));

page_header('Project controls: '.$project['name'], 'projects');
?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
  <div>
    <a class="small text-decoration-none" href="<?= BASE_URL ?>/admin/project_view.php?id=<?= $id ?>"><i class="bi bi-arrow-left me-1"></i>Back to project</a>
    <h4 class="fw-semibold mb-0 mt-1"><i class="bi bi-clipboard-data text-warning me-2"></i>Project control centre</h4>
    <div class="text-muted small"><?= e($project['name']) ?> · <?= e($project['company_name']) ?> · Client: <?= e($project['contact_person']) ?></div>
  </div>
  <a class="btn btn-brand btn-sm" target="_blank" href="<?= BASE_URL ?>/client/project_controls.php?id=<?= $id ?>"><i class="bi bi-eye me-1"></i>Preview client view</a>
</div>

<ul class="nav nav-tabs flex-wrap mb-4">
<?php
$labels=['dashboard'=>['Dashboard','bi-speedometer2'],'meetings'=>['Meetings / Minutes','bi-people'],'programme'=>['Programme','bi-calendar3'],'costs'=>['Cost Report','bi-cash-stack'],'cashflow'=>['Cashflow','bi-graph-up-arrow'],'activities'=>['Activity Schedule','bi-list-check'],'materials'=>['Material Tracking','bi-box-seam'],'issues'=>['Issues / Decisions ('.$openIssues.')','bi-exclamation-triangle']];
foreach($labels as $key=>$v): ?><li class="nav-item"><a class="nav-link <?= $tab===$key?'active':'' ?>" href="?id=<?= $id ?>&tab=<?= $key ?>"><i class="bi <?= $v[1] ?> me-1"></i><?= $v[0] ?></a></li><?php endforeach; ?>
</ul>

<?php if ($tab==='dashboard'): ?>
<div class="row g-3 mb-4">
  <div class="col-6 col-lg-3"><div class="card stat-tile shadow-sm h-100"><div class="card-body"><div class="value"><?= (float)$project['progress_percent'] ?>%</div><div class="label">Overall progress</div><div class="progress mt-2"><div class="progress-bar bg-warning" style="width:<?= (float)$project['progress_percent'] ?>%"></div></div></div></div></div>
  <div class="col-6 col-lg-3"><div class="card stat-tile shadow-sm h-100"><div class="card-body"><div class="value"><?= money($project['budget']) ?></div><div class="label">Approved budget</div></div></div></div>
  <div class="col-6 col-lg-3"><div class="card stat-tile shadow-sm h-100"><div class="card-body"><div class="value"><?= money($actualCostTotal) ?></div><div class="label">Actual cost captured</div></div></div></div>
  <div class="col-6 col-lg-3"><div class="card stat-tile shadow-sm h-100"><div class="card-body"><div class="value"><?= $openIssues ?></div><div class="label">Open issues</div></div></div></div>
</div>

<div class="row g-4">
  <div class="col-lg-7">
    <div class="card border-0 shadow-sm rounded-4 mb-4"><div class="card-body p-4">
      <h6 class="fw-semibold mb-3"><i class="bi bi-graph-up-arrow text-warning me-2"></i>Cashflow / burn-rate overview</h6>
      <?php if (!$cashList): ?><p class="text-muted small">No cashflow months have been entered yet.</p><?php else:
        $max=max(1,$plannedTotal,$actualCashTotal); $cumP=0; $cumA=0;
        $w=620; $h=230; $pad=38; $n=count($cashList); $ptsP=[]; $ptsA=[];
        foreach($cashList as $i=>$cf){$cumP+=(float)$cf['planned_expenditure'];$cumA+=(float)$cf['actual_expenditure'];$x=$pad+($n===1?0:($w-2*$pad)*$i/($n-1));$yP=$h-$pad-($cumP/$max)*($h-2*$pad);$yA=$h-$pad-($cumA/$max)*($h-2*$pad);$ptsP[]=round($x,1).','.round($yP,1);$ptsA[]=round($x,1).','.round($yA,1);}
      ?>
      <div class="table-responsive"><svg class="w-100" viewBox="0 0 <?= $w ?> <?= $h ?>" role="img" aria-label="Cumulative planned versus actual expenditure">
        <line x1="<?= $pad ?>" y1="<?= $h-$pad ?>" x2="<?= $w-$pad ?>" y2="<?= $h-$pad ?>" stroke="#adb5bd"/>
        <line x1="<?= $pad ?>" y1="<?= $pad ?>" x2="<?= $pad ?>" y2="<?= $h-$pad ?>" stroke="#adb5bd"/>
        <polyline fill="none" stroke="#b7791f" stroke-width="4" points="<?= implode(' ',$ptsP) ?>"/>
        <polyline fill="none" stroke="#198754" stroke-width="4" points="<?= implode(' ',$ptsA) ?>"/>
        <?php foreach($cashList as $i=>$cf): $x=$pad+($n===1?0:($w-2*$pad)*$i/($n-1)); ?>
          <text x="<?= $x ?>" y="<?= $h-10 ?>" font-size="11" text-anchor="middle"><?= e(date('M y',strtotime($cf['period_month']))) ?></text>
        <?php endforeach; ?>
      </svg></div>
      <div class="small d-flex gap-4 mt-2"><span><i class="bi bi-dash-lg text-warning"></i> Cumulative planned</span><span><i class="bi bi-dash-lg text-success"></i> Cumulative actual</span></div>
      <?php endif; ?>
      <div class="row small mt-3"><div class="col-4"><span class="text-muted">Planned</span><br><strong><?= money($plannedTotal) ?></strong></div><div class="col-4"><span class="text-muted">Actual</span><br><strong><?= money($actualCashTotal) ?></strong></div><div class="col-4"><span class="text-muted">Burn vs plan</span><br><strong><?= number_format($burnRatio,1) ?>%</strong></div></div>
    </div></div>
  </div>
  <div class="col-lg-5">
    <div class="card border-0 shadow-sm rounded-4 mb-4"><div class="card-body p-4">
      <h6 class="fw-semibold mb-3"><i class="bi bi-wallet2 text-warning me-2"></i>Commercial dashboard</h6>
      <div class="d-flex justify-content-between small py-2 border-bottom"><span>Approved budget</span><strong><?= money($project['budget']) ?></strong></div>
      <div class="d-flex justify-content-between small py-2 border-bottom"><span>Committed costs</span><strong><?= money($committedTotal) ?></strong></div>
      <div class="d-flex justify-content-between small py-2 border-bottom"><span>Actual costs</span><strong><?= money($actualCostTotal) ?></strong></div>
      <div class="d-flex justify-content-between small py-2 border-bottom"><span>Invoiced</span><strong><?= money($invoicedTotal) ?></strong></div>
      <div class="d-flex justify-content-between small py-2"><span>Paid</span><strong><?= money($paidTotal) ?></strong></div>
      <?php $variance=(float)$project['budget']-$actualCostTotal; ?>
      <div class="alert <?= $variance>=0?'alert-success':'alert-danger' ?> small mt-3 mb-0"><strong><?= $variance>=0?'Remaining budget':'Over budget' ?>:</strong> <?= money(abs($variance)) ?></div>
    </div></div>
    <div class="card border-0 shadow-sm rounded-4"><div class="card-body p-4">
      <h6 class="fw-semibold mb-3"><i class="bi bi-arrow-right-circle text-warning me-2"></i>Client communication</h6>
      <p class="small text-muted mb-2">Progress meetings include the client. Monthly programme and financial reporting can be supported by the control records on this page.</p>
      <a class="btn btn-outline-brand btn-sm" href="?id=<?= $id ?>&tab=meetings">Record meeting minutes</a>
      <a class="btn btn-outline-brand btn-sm" href="?id=<?= $id ?>&tab=issues">Escalate an issue</a>
    </div></div>
  </div>
</div>

<?php elseif ($tab==='meetings'): ?>
<div class="row g-4"><div class="col-lg-5"><div class="card border-0 shadow-sm rounded-4"><div class="card-body p-4">
<h6 class="fw-semibold mb-3">Record progress meeting</h6>
<form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="add_meeting">
<div class="mb-2"><label class="form-label small">Date & time</label><input class="form-control" type="datetime-local" name="meeting_date" value="<?= date('Y-m-d\TH:i') ?>" required></div>
<div class="mb-2"><label class="form-label small">Meeting type</label><input class="form-control" name="meeting_type" value="Monthly progress meeting"></div>
<div class="mb-2"><label class="form-label small">Attendees</label><textarea class="form-control" name="attendees" rows="2" placeholder="Project team; client; consultants"></textarea></div>
<div class="mb-2"><label class="form-label small">Agenda</label><textarea class="form-control" name="agenda" rows="2"></textarea></div>
<div class="mb-2"><label class="form-label small required">Minutes / decisions</label><textarea class="form-control" name="minutes" rows="5" required></textarea></div>
<div class="mb-2"><label class="form-label small">Client action / decision required</label><textarea class="form-control" name="client_action_required" rows="2"></textarea></div>
<div class="form-check mb-3"><input class="form-check-input" type="checkbox" name="client_present" id="clientPresent" checked><label class="form-check-label small" for="clientPresent">Client was present</label></div>
<button class="btn btn-brand btn-sm">Save minutes & notify client</button></form>
</div></div></div>
<div class="col-lg-7"><div class="card border-0 shadow-sm rounded-4"><div class="card-body p-4"><h6 class="fw-semibold mb-3">Meeting minutes history</h6>
<?php foreach($meetingList as $m): ?><div class="border-bottom pb-3 mb-3"><div class="d-flex justify-content-between"><strong><?= e($m['meeting_type']) ?></strong><span class="small text-muted"><?= nice_datetime($m['meeting_date']) ?></span></div><div class="small mt-1"><?= nl2br(e($m['minutes'])) ?></div><?php if($m['client_action_required']): ?><div class="alert alert-warning small mt-2 mb-0"><strong>Client action:</strong> <?= nl2br(e($m['client_action_required'])) ?></div><?php endif; ?><div class="text-muted small mt-2"><?= $m['client_present']?'Client present':'Client not recorded as present' ?> · <?= e($m['author']??'-') ?></div></div><?php endforeach; if(!$meetingList): ?><p class="text-muted small">No meetings recorded.</p><?php endif; ?>
</div></div></div></div>

<?php elseif ($tab==='programme'): ?>
<?php
$editProgrammeId = max(0, (int)($_GET['edit_programme'] ?? 0));
$editProgramme = null;
if ($editProgrammeId) {
    foreach ($programmeList as $item) {
        if ((int)$item['id'] === $editProgrammeId) { $editProgramme = $item; break; }
    }
}
?>
<div class="row g-4">
<div class="col-lg-5"><div class="card border-0 shadow-sm rounded-4"><div class="card-body p-4">
<h6 class="fw-semibold mb-3"><?= $editProgramme ? 'Edit programme activity' : 'Add programme activity' ?></h6>
<form method="post">
<?= csrf_field() ?>
<input type="hidden" name="action" value="<?= $editProgramme ? 'update_programme' : 'add_programme' ?>">
<?php if ($editProgramme): ?><input type="hidden" name="programme_id" value="<?= (int)$editProgramme['id'] ?>"><?php endif; ?>
<div class="mb-3"><label class="form-label" for="prog_activity">Activity *</label><input id="prog_activity" class="form-control" name="activity" maxlength="180" required value="<?= e($editProgramme['activity'] ?? '') ?>"></div>
<div class="mb-3"><label class="form-label" for="prog_actual_start">Actual start</label><input id="prog_actual_start" class="form-control" name="actual_start" type="date" value="<?= e($editProgramme['actual_start'] ?? '') ?>"></div>
<div class="mb-3"><label class="form-label" for="prog_actual_finish">Actual finish</label><input id="prog_actual_finish" class="form-control" name="actual_finish" type="date" value="<?= e($editProgramme['actual_finish'] ?? '') ?>"></div>
<div class="mb-3"><label class="form-label" for="prog_percent">Progress %</label><input id="prog_percent" class="form-control" name="percent_complete" type="number" step="0.01" min="0" max="100" required value="<?= e((string)($editProgramme['percent_complete'] ?? '0')) ?>"></div>
<div class="mb-3"><label class="form-label" for="prog_status">Status</label><select id="prog_status" class="form-select" name="status"><?php foreach (['not_started'=>'Not started','in_progress'=>'In progress','complete'=>'Complete','delayed'=>'Delayed'] as $k=>$v): ?><option value="<?= $k ?>" <?= ($editProgramme['status'] ?? 'not_started') === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?></select></div>
<div class="mb-3"><label class="form-label" for="prog_notes">Notes</label><textarea id="prog_notes" class="form-control" name="notes" rows="3"><?= e($editProgramme['notes'] ?? '') ?></textarea></div>
<button type="submit" class="btn btn-brand btn-sm"><?= $editProgramme ? 'Save changes' : 'Add activity' ?></button>
<?php if ($editProgramme): ?><a class="btn btn-outline-secondary btn-sm ms-2" href="<?= url('admin/project_controls.php?id='.$id.'&tab=programme') ?>">Cancel editing</a><?php endif; ?>
</form></div></div></div>
<div class="col-lg-7"><div class="card border-0 shadow-sm rounded-4"><div class="card-body p-4">
<style>
/* Match the outlined Actions buttons shown in the requested reference screenshot. */
.rg-programme-actions { display:flex; align-items:center; gap:8px; flex-wrap:nowrap; white-space:nowrap; }
.rg-programme-delete-form { margin:0; padding:0; display:inline-flex; }
.rg-programme-action { appearance:none; display:inline-flex; align-items:center; justify-content:center; min-height:46px; padding:10px 20px; border:1px solid; border-radius:12px; background:#fff; font:inherit; font-size:16px; font-weight:500; line-height:1.4; cursor:pointer; transition:background-color .15s ease; }
.rg-programme-edit { border-color:#3269ff; color:#3269ff; }
.rg-programme-edit:hover, .rg-programme-edit:focus-visible { background:#edf3ff; color:#2458e5; }
.rg-programme-delete { border-color:#ec3940; color:#df2932; }
.rg-programme-delete:hover, .rg-programme-delete:focus-visible { background:#fff0f0; color:#c92027; }
.rg-programme-action:focus-visible { outline:3px solid rgba(50,105,255,.25); outline-offset:2px; }
</style>
<h6 class="fw-semibold mb-3">Programme activities</h6><div class="table-responsive"><table class="table table-sm align-middle"><thead><tr><th>Activity</th><th>Actual dates</th><th>Progress</th><th>Status</th><th>Actions</th></tr></thead><tbody>
<?php foreach ($programmeList as $r): ?>
<tr>
<td><strong><?= e($r['activity']) ?></strong><?php if (!empty($r['notes'])): ?><div class="small text-muted"><?= e($r['notes']) ?></div><?php endif; ?></td>
<td class="small"><?= nice_date($r['actual_start']) ?><br><?= nice_date($r['actual_finish']) ?></td>
<td style="min-width:95px"><div class="progress"><div class="progress-bar <?= $r['status']==='delayed'?'bg-danger':($r['status']==='complete'?'bg-success':'bg-warning') ?>" style="width:<?= max(0,min(100,(float)$r['percent_complete'])) ?>%"></div></div><span class="small"><?= (float)$r['percent_complete'] ?>%</span></td>
<td><?= badge(ucwords(str_replace('_',' ',$r['status'])),$r['status']==='delayed'?'danger':($r['status']==='complete'?'success':'primary')) ?></td>
<td style="min-width:200px">
  <div class="rg-programme-actions">
    <button type="button" class="rg-programme-action rg-programme-edit" onclick="toggleProgrammeEditor(<?= (int)$r['id'] ?>,this)" aria-controls="programmeEdit<?= (int)$r['id'] ?>" aria-expanded="false">Edit</button>
    <form method="post" class="rg-programme-delete-form" onsubmit="return confirm('Delete this programme activity permanently? This action cannot be undone.');">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="delete_programme">
      <input type="hidden" name="programme_id" value="<?= (int)$r['id'] ?>">
      <button type="submit" class="rg-programme-action rg-programme-delete" aria-label="Delete <?= e($r['activity']) ?>">Delete</button>
    </form>
  </div>
</td>
</tr>
<tr id="programmeEdit<?= (int)$r['id'] ?>" style="display:none" class="programme-edit-row">
  <td colspan="5" class="p-3 bg-light">
    <form method="post" class="bg-white border rounded-3 p-3">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="update_programme">
      <input type="hidden" name="programme_id" value="<?= (int)$r['id'] ?>">
      <h6 class="fw-semibold mb-3">Edit: <?= e($r['activity']) ?></h6>
      <div class="row g-3">
        <div class="col-md-12"><label class="form-label" for="editProgName<?= (int)$r['id'] ?>">Activity *</label><input id="editProgName<?= (int)$r['id'] ?>" class="form-control" name="activity" value="<?= e($r['activity']) ?>" maxlength="180" required></div>
        <div class="col-md-6"><label class="form-label" for="editProgStart<?= (int)$r['id'] ?>">Actual start</label><input id="editProgStart<?= (int)$r['id'] ?>" type="date" class="form-control" name="actual_start" value="<?= e($r['actual_start'] ?? '') ?>"></div>
        <div class="col-md-6"><label class="form-label" for="editProgFinish<?= (int)$r['id'] ?>">Actual finish</label><input id="editProgFinish<?= (int)$r['id'] ?>" type="date" class="form-control" name="actual_finish" value="<?= e($r['actual_finish'] ?? '') ?>"></div>
        <div class="col-md-6"><label class="form-label" for="editProgProgress<?= (int)$r['id'] ?>">Progress %</label><input id="editProgProgress<?= (int)$r['id'] ?>" type="number" min="0" max="100" step="0.01" class="form-control" name="percent_complete" value="<?= e((string)$r['percent_complete']) ?>" required></div>
        <div class="col-md-6"><label class="form-label" for="editProgStatus<?= (int)$r['id'] ?>">Status</label><select id="editProgStatus<?= (int)$r['id'] ?>" name="status" class="form-select"><?php foreach (['not_started'=>'Not started','in_progress'=>'In progress','complete'=>'Complete','delayed'=>'Delayed'] as $statusValue=>$statusLabel): ?><option value="<?= $statusValue ?>" <?= $r['status']===$statusValue?'selected':'' ?>><?= $statusLabel ?></option><?php endforeach; ?></select></div>
        <div class="col-12"><label class="form-label" for="editProgNotes<?= (int)$r['id'] ?>">Notes</label><textarea id="editProgNotes<?= (int)$r['id'] ?>" name="notes" rows="2" class="form-control"><?= e($r['notes'] ?? '') ?></textarea></div>
        <div class="col-12"><button type="submit" class="btn btn-success btn-sm"><i class="bi bi-check2-circle me-1"></i> Save changes</button> <button type="button" class="btn btn-outline-secondary btn-sm" onclick="toggleProgrammeEditor(<?= (int)$r['id'] ?>)">Cancel</button></div>
      </div>
    </form>
  </td>
</tr>
<?php endforeach; if (!$programmeList): ?><tr><td colspan="5" class="text-muted small">No programme activities.</td></tr><?php endif; ?>
</tbody></table></div></div></div></div></div>
<script>
function toggleProgrammeEditor(id, trigger) {
  const target = document.getElementById('programmeEdit' + id);
  if (!target) return;
  const isOpen = target.style.display !== 'none';
  document.querySelectorAll('.programme-edit-row').forEach(row => { row.style.display = 'none'; });
  document.querySelectorAll('[aria-controls^="programmeEdit"]').forEach(button => { button.setAttribute('aria-expanded','false'); });
  if (!isOpen) {
    target.style.display = 'table-row';
    const button = trigger || document.querySelector('[aria-controls="programmeEdit'+id+'"]');
    if (button) button.setAttribute('aria-expanded','true');
    target.scrollIntoView({behavior:'smooth', block:'nearest'});
  }
}
</script>

<?php elseif ($tab==='costs'): ?>
<style>
.rg-cost-actions{display:flex;align-items:center;gap:8px;white-space:nowrap}
.rg-cost-actions form{margin:0}
.rg-cost-btn{display:inline-flex;align-items:center;justify-content:center;min-height:42px;padding:9px 16px;border:1px solid;border-radius:12px;background:#fff;font-size:15px;font-weight:500;cursor:pointer}
.rg-cost-edit{border-color:#3269ff;color:#3269ff}.rg-cost-edit:hover{background:#edf3ff}
.rg-cost-delete{border-color:#ec3940;color:#df2932}.rg-cost-delete:hover{background:#fff0f0}
</style>
<div class="row g-4">
 <div class="col-lg-5"><div class="card border-0 shadow-sm rounded-4"><div class="card-body p-4">
  <h6 class="fw-semibold mb-3">Add cost report entry</h6>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="add_cost">
    <div class="mb-2"><label class="form-label small">Date</label><input class="form-control" type="date" name="cost_date" value="<?= date('Y-m-d') ?>" required></div>
    <div class="mb-2"><label class="form-label small">Category</label><input class="form-control" name="category" placeholder="Labour, Materials, Plant, Subcontractor..." required></div>
    <div class="mb-2"><label class="form-label small">Description</label><input class="form-control" name="description"></div>
    <div class="mb-2"><label class="form-label small">Supplier</label><input class="form-control" name="supplier"></div>
    <div class="mb-2"><label class="form-label small">Reference</label><input class="form-control" name="reference_no"></div>
    <div class="row g-2 mb-3"><div class="col-6"><label class="form-label small">Committed</label><input class="form-control" type="number" step="0.01" min="0" name="committed_amount" value="0" required></div><div class="col-6"><label class="form-label small">Actual</label><input class="form-control" type="number" step="0.01" min="0" name="actual_amount" value="0" required></div></div>
    <button class="btn btn-brand btn-sm" type="submit">Add cost</button>
  </form>
 </div></div></div>
 <div class="col-lg-7"><div class="card border-0 shadow-sm rounded-4"><div class="card-body p-4">
  <h6 class="fw-semibold mb-3">Cost report</h6>
  <div class="table-responsive"><table class="table table-sm align-middle"><thead><tr><th>Date</th><th>Category</th><th>Description</th><th class="text-end">Committed</th><th class="text-end">Actual</th><th>Actions</th></tr></thead><tbody>
   <?php foreach($costList as $r): ?>
   <tr>
    <td class="small"><?= nice_date($r['cost_date']) ?></td><td><?= e($r['category']) ?></td>
    <td class="small"><?= e($r['description']??'-') ?></td><td class="text-end small"><?= money($r['committed_amount']) ?></td>
    <td class="text-end small"><?= money($r['actual_amount']) ?></td>
    <td><div class="rg-cost-actions">
      <button type="button" class="rg-cost-btn rg-cost-edit" data-bs-toggle="collapse" data-bs-target="#costEdit<?= (int)$r['id'] ?>" aria-controls="costEdit<?= (int)$r['id'] ?>" aria-expanded="false">Edit</button>
      <form method="post" onsubmit="return confirm('Delete this cost report entry? This cannot be undone.');"><?= csrf_field() ?><input type="hidden" name="action" value="delete_cost"><input type="hidden" name="cost_id" value="<?= (int)$r['id'] ?>"><button type="submit" class="rg-cost-btn rg-cost-delete">Delete</button></form>
    </div></td>
   </tr>
   <tr class="collapse" id="costEdit<?= (int)$r['id'] ?>"><td colspan="6" class="p-3 bg-light rounded-3">
     <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="update_cost"><input type="hidden" name="cost_id" value="<?= (int)$r['id'] ?>">
     <div class="row g-2">
      <div class="col-md-4"><label class="form-label small">Date</label><input type="date" name="cost_date" class="form-control" value="<?= e($r['cost_date']) ?>" required></div>
      <div class="col-md-8"><label class="form-label small">Category</label><input name="category" class="form-control" value="<?= e($r['category']) ?>" required></div>
      <div class="col-md-12"><label class="form-label small">Description</label><input name="description" class="form-control" value="<?= e($r['description']??'') ?>"></div>
      <div class="col-md-6"><label class="form-label small">Supplier</label><input name="supplier" class="form-control" value="<?= e($r['supplier']??'') ?>"></div>
      <div class="col-md-6"><label class="form-label small">Reference</label><input name="reference_no" class="form-control" value="<?= e($r['reference_no']??'') ?>"></div>
      <div class="col-md-6"><label class="form-label small">Committed</label><input type="number" min="0" step="0.01" name="committed_amount" class="form-control" value="<?= e((string)$r['committed_amount']) ?>" required></div>
      <div class="col-md-6"><label class="form-label small">Actual</label><input type="number" min="0" step="0.01" name="actual_amount" class="form-control" value="<?= e((string)$r['actual_amount']) ?>" required></div>
      <div class="col-12"><button type="submit" class="btn btn-brand btn-sm">Save changes</button> <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="collapse" data-bs-target="#costEdit<?= (int)$r['id'] ?>">Cancel</button></div>
     </div></form>
   </td></tr>
   <?php endforeach; if(!$costList): ?><tr><td colspan="6" class="text-muted small">No cost entries.</td></tr><?php endif; ?>
  </tbody></table></div>
  <div class="row mt-2 small"><div class="col-6">Committed: <strong><?= money($committedTotal) ?></strong></div><div class="col-6">Actual: <strong><?= money($actualCostTotal) ?></strong></div></div>
 </div></div></div>
</div>

<?php elseif ($tab==='cashflow'): ?>
<div class="row g-4"><div class="col-lg-5"><div class="card border-0 shadow-sm rounded-4"><div class="card-body p-4"><h6 class="fw-semibold mb-3">Monthly cashflow</h6>
<form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="add_cashflow"><div class="mb-2"><label class="form-label small">Month</label><input class="form-control" type="month" name="period_month" value="<?= date('Y-m') ?>" required></div><div class="row g-2 mb-2"><div class="col-6"><label class="form-label small">Planned expenditure</label><input class="form-control" type="number" step="0.01" min="0" name="planned_expenditure" required></div><div class="col-6"><label class="form-label small">Actual expenditure</label><input class="form-control" type="number" step="0.01" min="0" name="actual_expenditure" required></div></div><div class="mb-3"><label class="form-label small">Notes</label><textarea class="form-control" name="notes" rows="2"></textarea></div><button class="btn btn-brand btn-sm">Save month</button></form></div></div></div>
<div class="col-lg-7"><div class="card border-0 shadow-sm rounded-4"><div class="card-body p-4"><h6 class="fw-semibold mb-3">Burn-rate table</h6><div class="table-responsive"><table class="table table-sm"><thead><tr><th>Month</th><th class="text-end">Plan</th><th class="text-end">Actual</th><th class="text-end">Variance</th></tr></thead><tbody>
<?php foreach($cashList as $r): $var=(float)$r['planned_expenditure']-(float)$r['actual_expenditure']; ?><tr><td><?= nice_date($r['period_month']) ?></td><td class="text-end"><?= money($r['planned_expenditure']) ?></td><td class="text-end"><?= money($r['actual_expenditure']) ?></td><td class="text-end <?= $var<0?'text-danger':'text-success' ?>"><?= money($var) ?></td></tr><?php endforeach; if(!$cashList): ?><tr><td colspan="4" class="text-muted small">No cashflow entries.</td></tr><?php endif; ?></tbody></table></div></div></div></div></div>

<?php elseif ($tab==='activities'): ?>
<div class="row g-4">
  <div class="col-lg-5"><div class="card border-0 shadow-sm rounded-4"><div class="card-body p-4">
    <h6 class="fw-semibold mb-3">Add activity</h6>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="add_activity">
      <div class="mb-2"><label class="form-label required">Activity</label><input class="form-control" name="activity" maxlength="180" required></div>
      <div class="row g-2 mb-2"><div class="col-6"><label class="form-label">Planned date</label><input class="form-control" type="date" name="planned_date"></div><div class="col-6"><label class="form-label">Actual date</label><input class="form-control" type="date" name="actual_date"></div></div>
      <div class="mb-2"><label class="form-label">Status</label><select class="form-select" name="status"><option value="planned">Planned</option><option value="in_progress">In progress</option><option value="complete">Complete</option><option value="delayed">Delayed</option></select></div>
      <div class="mb-3"><label class="form-label">Notes</label><textarea class="form-control" name="notes" rows="2"></textarea></div>
      <button class="btn btn-brand">Add activity</button>
    </form>
    <p class="form-text mt-2">Completed activities require an actual date. Dates are checked when saving.</p>
  </div></div></div>
  <div class="col-lg-7"><div class="card border-0 shadow-sm rounded-4"><div class="card-body p-4">
    <h6 class="fw-semibold mb-3">Activity schedule (<?= count($activityList) ?>)</h6>
    <div class="table-responsive"><table class="table table-sm align-middle"><thead><tr><th>Activity</th><th>Planned</th><th>Actual</th><th>Status</th><th>Actions</th></tr></thead><tbody>
    <?php foreach($activityList as $r): ?><tr>
      <td><?= e($r['activity']) ?><div class="small text-muted"><?= e($r['notes']??'') ?></div></td><td><?= nice_date($r['planned_date']) ?></td><td><?= nice_date($r['actual_date']) ?></td><td><?= badge(ucwords(str_replace('_',' ',$r['status'])),$r['status']==='delayed'?'danger':($r['status']==='complete'?'success':'primary')) ?></td>
      <td class="text-nowrap"><button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="collapse" data-bs-target="#editActivity<?= (int)$r['id'] ?>" aria-label="Edit activity">Edit</button> <form method="post" class="d-inline" onsubmit="return confirm('Delete this activity?')"><?= csrf_field() ?><input type="hidden" name="action" value="delete_activity"><input type="hidden" name="activity_id" value="<?= (int)$r['id'] ?>"><button class="btn btn-sm btn-outline-danger">Delete</button></form></td>
    </tr><tr class="collapse" id="editActivity<?= (int)$r['id'] ?>"><td colspan="5"><form method="post" class="p-3 bg-light rounded-3"><?= csrf_field() ?><input type="hidden" name="action" value="edit_activity"><input type="hidden" name="activity_id" value="<?= (int)$r['id'] ?>"><div class="row g-2">
      <div class="col-md-12"><label class="form-label small">Activity</label><input class="form-control" name="activity" maxlength="180" required value="<?= e($r['activity']) ?>"></div>
      <div class="col-md-6"><label class="form-label small">Planned</label><input type="date" class="form-control" name="planned_date" value="<?= e($r['planned_date'] ?? '') ?>"></div>
      <div class="col-md-6"><label class="form-label small">Actual</label><input type="date" class="form-control" name="actual_date" value="<?= e($r['actual_date'] ?? '') ?>"></div>
      <div class="col-md-6"><label class="form-label small">Status</label><select class="form-select" name="status"><?php foreach(['planned'=>'Planned','in_progress'=>'In progress','complete'=>'Complete','delayed'=>'Delayed'] as $key=>$label): ?><option value="<?= $key ?>" <?= $r['status']===$key?'selected':'' ?>><?= $label ?></option><?php endforeach; ?></select></div>
      <div class="col-md-12"><label class="form-label small">Notes</label><textarea class="form-control" name="notes" rows="2"><?= e($r['notes']??'') ?></textarea></div>
      <div class="col-12"><button class="btn btn-sm btn-brand">Save changes</button></div>
    </div></form></td></tr><?php endforeach; ?>
    <?php if (!$activityList): ?><tr><td colspan="5" class="text-muted small">No activities yet. Add the first activity using the form.</td></tr><?php endif; ?>
    </tbody></table></div>
  </div></div></div>
</div>

<?php elseif ($tab==='materials'): ?>
<div class="row g-4">
  <div class="col-lg-5"><div class="card border-0 shadow-sm rounded-4"><div class="card-body p-4">
    <h6 class="fw-semibold mb-3">Material tracking register</h6>
    <?php if (!$materials): ?><div class="alert alert-warning">Add materials in the main Materials module before creating tracking entries.</div><?php endif; ?>
    <form method="post" id="materialTrackingForm">
      <?= csrf_field() ?><input type="hidden" name="action" value="add_material_tracking">
      <div class="mb-3"><label class="form-label" for="mtMaterial">Material</label>
        <select class="form-select" name="material_id" id="mtMaterial" required <?php if (!$materials) echo 'disabled'; ?>>
          <?php foreach ($materials as $m): ?><option value="<?= (int)$m['id'] ?>"><?= e($m['name']) ?> (<?= e($m['unit']) ?>)</option><?php endforeach; ?>
        </select>
      </div>
      <div class="row g-3 mb-3">
        <?php foreach ([['required_qty','Required'],['ordered_qty','Ordered'],['delivered_qty','Delivered'],['used_qty','Used']] as $f): ?>
        <div class="col-6"><label for="mt_<?= $f[0] ?>" class="form-label"><?= $f[1] ?></label>
          <input id="mt_<?= $f[0] ?>" class="form-control mt-quantity" type="number" min="0" max="9999999999" step="0.01" name="<?= $f[0] ?>" value="0" required>
        </div><?php endforeach; ?>
        <div class="col-6"><label class="form-label" for="mtShortage">Shortage (auto calculated)</label><input id="mtShortage" class="form-control" type="number" value="0" readonly aria-describedby="mtShortageHelp"></div>
      </div>
      <div class="form-text mb-3" id="mtShortageHelp">Shortage = max(Required - Delivered, 0). Existing entries for the selected material are updated instead of duplicated.</div>
      <div class="mb-3"><label class="form-label" for="mtDelivery">Expected delivery</label><input id="mtDelivery" class="form-control" type="date" name="expected_delivery"></div>
      <div class="mb-3"><label class="form-label" for="mtStatus">Status</label><select id="mtStatus" class="form-select" name="status">
        <option value="planned">Planned</option><option value="ordered">Ordered</option><option value="part_delivered">Part delivered</option><option value="delivered">Delivered</option><option value="shortage">Shortage</option>
      </select></div>
      <div class="mb-3"><label class="form-label" for="mtNotes">Notes</label><textarea id="mtNotes" class="form-control" name="notes" rows="3"></textarea></div>
      <button class="btn btn-brand" type="submit" <?= !$materials?'disabled':'' ?>>Save tracking entry</button>
      <button class="btn btn-outline-secondary ms-2" type="button" id="mtClear">Clear</button>
    </form>
  </div></div></div>
  <div class="col-lg-7"><div class="card border-0 shadow-sm rounded-4"><div class="card-body p-4">
    <h6 class="fw-semibold mb-3">Material register</h6><div class="table-responsive"><table class="table table-sm align-middle">
      <thead><tr><th>Material</th><th>Required</th><th>Ordered</th><th>Delivered</th><th>Used</th><th>Shortage</th><th>Status</th><th>Action</th></tr></thead>
      <tbody><?php foreach ($materialList as $r): ?><tr>
        <td><?= e($r['material_name']) ?><div class="small text-muted"><?= $r['expected_delivery']?nice_date($r['expected_delivery']):'' ?></div></td>
        <td><?= (float)$r['required_qty'] ?> <?= e($r['unit']) ?></td><td><?= (float)$r['ordered_qty'] ?></td><td><?= (float)$r['delivered_qty'] ?></td><td><?= (float)$r['used_qty'] ?></td>
        <td class="<?= (float)$r['shortage_qty']>0?'text-danger fw-semibold':'' ?>"><?= (float)$r['shortage_qty'] ?></td>
        <td><?= badge(ucwords(str_replace('_',' ',$r['status'])),$r['status']==='shortage'?'danger':($r['status']==='delivered'?'success':'primary')) ?></td>
        <td><button type="button" class="btn btn-sm btn-outline-primary mt-edit" data-material="<?= (int)$r['material_id'] ?>" data-required="<?= (float)$r['required_qty'] ?>" data-ordered="<?= (float)$r['ordered_qty'] ?>" data-delivered="<?= (float)$r['delivered_qty'] ?>" data-used="<?= (float)$r['used_qty'] ?>" data-delivery="<?= e($r['expected_delivery']??'') ?>" data-status="<?= e($r['status']) ?>" data-notes="<?= e($r['notes']??'') ?>">Edit</button></td>
      </tr><?php endforeach; if (!$materialList): ?><tr><td colspan="8" class="text-muted small">No material tracking entries. Use the form to add one.</td></tr><?php endif; ?></tbody>
    </table></div>
  </div></div></div>
</div>
<script>
(function () {
  const form = document.getElementById('materialTrackingForm');
  if (!form) return;
  const value = name => form.elements[name];
  const recalc = () => { document.getElementById('mtShortage').value = Math.max(0, (parseFloat(value('required_qty').value) || 0) - (parseFloat(value('delivered_qty').value) || 0)).toFixed(2); };
  form.querySelectorAll('.mt-quantity').forEach(el => el.addEventListener('input', recalc));
  form.addEventListener('submit', ev => {
    const ordered = parseFloat(value('ordered_qty').value) || 0;
    const delivered = parseFloat(value('delivered_qty').value) || 0;
    const used = parseFloat(value('used_qty').value) || 0;
    if (delivered > ordered || used > delivered) {
      ev.preventDefault();
      alert('Check quantities: Delivered must not exceed Ordered, and Used must not exceed Delivered.');
    }
  });
  document.querySelectorAll('.mt-edit').forEach(btn => btn.addEventListener('click', () => {
    value('material_id').value = btn.dataset.material;
    ['required','ordered','delivered','used'].forEach(k => { value(k+'_qty').value = btn.dataset[k]; });
    value('expected_delivery').value = btn.dataset.delivery;
    value('status').value = btn.dataset.status;
    value('notes').value = btn.dataset.notes;
    recalc();
    form.scrollIntoView({behavior:'smooth',block:'start'});
  }));
  document.getElementById('mtClear').addEventListener('click', () => {
    form.reset(); recalc();
  });
  recalc();
})();
</script>

<?php elseif ($tab==='issues'): ?>
<div class="row g-4"><div class="col-lg-5"><div class="card border-0 shadow-sm rounded-4"><div class="card-body p-4"><h6 class="fw-semibold mb-3">Record / escalate issue</h6><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="add_issue"><div class="mb-2"><label class="form-label small required">Title</label><input class="form-control" name="title" required></div><div class="row g-2 mb-2"><div class="col-6"><label class="form-label small">Type</label><select class="form-select" name="issue_type"><?php foreach(['delay','material_shortage','design','commercial','quality','safety','other'] as $v): ?><option value="<?= $v ?>"><?= ucwords(str_replace('_',' ',$v)) ?></option><?php endforeach; ?></select></div><div class="col-6"><label class="form-label small">Severity</label><select class="form-select" name="severity"><?php foreach(['low','medium','high','critical'] as $v): ?><option value="<?= $v ?>"><?= ucfirst($v) ?></option><?php endforeach; ?></select></div></div><div class="mb-2"><label class="form-label small">Description</label><textarea class="form-control" name="description" rows="3"></textarea></div><div class="row g-2 mb-2"><div class="col-6"><label class="form-label small">Programme impact (days)</label><input class="form-control" type="number" name="impact_programme_days" value="0"></div><div class="col-6"><label class="form-label small">Cost impact</label><input class="form-control" type="number" step="0.01" min="0" name="impact_cost" value="0"></div></div><div class="mb-2"><label class="form-label small">Mitigation / next step</label><textarea class="form-control" name="mitigation" rows="3"></textarea></div><div class="mb-2"><label class="form-label small">Client decision</label><textarea class="form-control" name="client_decision" rows="2" placeholder="Decision received or pending"></textarea></div><div class="form-check mb-3"><input class="form-check-input" type="checkbox" name="escalated_to_client" id="escClient"><label class="form-check-label small" for="escClient">Escalate to client and send portal notification</label></div><button class="btn btn-brand btn-sm">Save issue</button></form></div></div></div>
<div class="col-lg-7"><div class="card border-0 shadow-sm rounded-4"><div class="card-body p-4"><h6 class="fw-semibold mb-3">Issues and decisions</h6><?php foreach($issueList as $r): ?><div class="border-bottom pb-3 mb-3"><div class="d-flex flex-wrap justify-content-between gap-2"><strong><?= e($r['title']) ?></strong><?= badge(ucfirst($r['severity']),$r['severity']==='critical'||$r['severity']==='high'?'danger':($r['severity']==='medium'?'warning':'secondary')) ?></div><div class="small text-muted mt-1"><?= ucwords(str_replace('_',' ',$r['issue_type'])) ?> · <?= nice_datetime($r['created_at']) ?> · <?= e($r['reporter']??'-') ?></div><p class="small mb-1 mt-2"><?= nl2br(e($r['description']??'')) ?></p><div class="small"><strong>Impact:</strong> <?= (int)$r['impact_programme_days'] ?> day(s), <?= money($r['impact_cost']) ?></div><?php if($r['mitigation']): ?><div class="small mt-1"><strong>Mitigation:</strong> <?= nl2br(e($r['mitigation'])) ?></div><?php endif; ?><div class="mt-2"><?= badge(ucwords(str_replace('_',' ',$r['status'])),$r['status']==='closed'?'success':($r['status']==='escalated'?'danger':'primary')) ?> <?= $r['escalated_to_client']?badge('Client escalated','warning'):'' ?></div><form method="post" class="mt-3 p-3 rounded border bg-light">
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="update_issue">
  <input type="hidden" name="issue_id" value="<?= (int)$r['id'] ?>">
  <label class="form-label small fw-semibold" for="issue-status-<?= (int)$r['id'] ?>">Update issue status</label>
  <select class="form-select form-select-sm mb-2" id="issue-status-<?= (int)$r['id'] ?>" name="issue_status" required>
    <?php foreach (['open'=>'Open','under_review'=>'Under review','escalated'=>'Escalated','mitigated'=>'Mitigated','closed'=>'Closed / resolved'] as $value=>$label): ?>
      <option value="<?= e($value) ?>" <?= $r['status']===$value?'selected':'' ?>><?= e($label) ?></option>
    <?php endforeach; ?>
  </select>
  <label class="form-label small fw-semibold" for="issue-note-<?= (int)$r['id'] ?>">Corrective action / verification note</label>
  <textarea class="form-control form-control-sm mb-2" id="issue-note-<?= (int)$r['id'] ?>" name="resolution_note" rows="2" placeholder="Describe what was done and how it was verified (required to close)"></textarea>
  <button type="submit" class="btn btn-brand btn-sm">Save issue status</button>
</form>
<?php if($r['client_decision']): ?><div class="alert alert-light small mt-2 mb-0"><strong>Client decision:</strong> <?= nl2br(e($r['client_decision'])) ?></div><?php endif; ?></div><?php endforeach; if(!$issueList): ?><p class="text-muted small">No project issues recorded.</p><?php endif; ?></div></div></div></div>
<?php endif; ?>
<?php page_footer(); ?>

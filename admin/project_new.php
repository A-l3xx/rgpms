<?php
/**
 * RG PMS - Admin: Create / Edit project
 */
require_once __DIR__ . '/../includes/layout.php';
require_role('admin');

$pdo     = db();
$editId  = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$isEdit  = $editId > 0;
$errors  = [];

$proj = [
    'id'               => 0,
    'name'             => '',
    'client_id'        => max(0, (int)($_GET['client_id'] ?? 0)),
    'location'         => '',
    'project_manager_id' => '',
    'build_type' => '',
    'square_meters' => '',
    'start_date' => '',
    'actual_completion_date' => '',
    'description'      => '',
    'target_deadline'  => '',
    'budget'           => '',
    'status'           => 'not_yet_commenced',
    'progress_percent' => 0,
];

// ---- Column detection ----
$pCols = $pdo->query("SHOW COLUMNS FROM projects")->fetchAll(PDO::FETCH_COLUMN);
$hasBudget = in_array('budget', $pCols);
$hasDesc   = in_array('description', $pCols);
$hasStatus = in_array('status', $pCols);
$hasProg   = in_array('progress_percent', $pCols);

// ---- Load existing ----
if ($isEdit) {
    $stmt = $pdo->prepare('SELECT * FROM projects WHERE id = ? LIMIT 1');
    $stmt->execute([$editId]);
    $row = $stmt->fetch();
    if (!$row) {
        flash_set('error', 'Project not found.');
        redirect('admin/projects.php');
    }
    $proj = array_merge($proj, $row);
    $proj['status'] = normalise_project_status($proj['status'] ?? 'not_yet_commenced');
}

// ---- Clients for dropdown ----
// Only assign projects to profiles that have an active client portal account.
// An unlinked profile cannot appear in any client's dashboard.
$clients = $pdo->query("SELECT c.id, c.company_name FROM clients c
    JOIN users u ON u.id = c.user_id AND u.is_active = 1
    JOIN roles r ON r.id = u.role_id AND r.name = 'client'
    ORDER BY c.company_name ASC")->fetchAll();
$managers = $pdo->query("SELECT u.id, u.full_name FROM users u JOIN roles r ON r.id=u.role_id WHERE r.name='admin' AND u.is_active=1 ORDER BY u.full_name")->fetchAll();

// ---- Handle submit ----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $proj['name']             = trim($_POST['name'] ?? '');
    $proj['client_id']        = (int)($_POST['client_id'] ?? 0);
    $proj['location']         = trim($_POST['location'] ?? '');
    $proj['project_manager_id'] = (int)($_POST['project_manager_id'] ?? 0);
    $proj['build_type'] = trim($_POST['build_type'] ?? '');
    $proj['square_meters'] = trim($_POST['square_meters'] ?? '');
    $proj['start_date'] = trim($_POST['start_date'] ?? '');
    $proj['actual_completion_date'] = trim($_POST['actual_completion_date'] ?? '');
    $proj['description']      = trim($_POST['description'] ?? '');
    $proj['target_deadline']  = trim($_POST['target_deadline'] ?? '');
    $proj['budget']           = trim($_POST['budget'] ?? '');
    $proj['status']           = normalise_project_status($_POST['status'] ?? 'not_yet_commenced');
    $proj['progress_percent'] = max(0, min(100, (float)($_POST['progress_percent'] ?? 0)));

    if ($proj['name'] === '')      $errors[] = 'Project name is required.';
    if (!$proj['client_id'])       $errors[] = 'Choose a client with an active portal account before saving the project. You can create one from Admin → Clients.';
    if ($proj['client_id'] && !in_array($proj['client_id'], array_map(fn($c) => (int)$c['id'], $clients), true)) $errors[] = 'The selected client has no active linked portal account. Open Admin > Repair client links before assigning a project.';
    if ($proj['square_meters'] !== '' && (!is_numeric($proj['square_meters']) || (float)$proj['square_meters'] < 0)) $errors[] = 'Square metreage must be a non-negative number.';
    if ($proj['project_manager_id'] && !in_array($proj['project_manager_id'], array_map(fn($m)=>(int)$m['id'], $managers), true)) $errors[] = 'Select a valid project manager.';
    if ($proj['start_date'] && $proj['target_deadline'] && $proj['start_date'] > $proj['target_deadline']) $errors[] = 'Target deadline must not precede start date.';
    if ($proj['actual_completion_date'] && $proj['start_date'] && $proj['actual_completion_date'] < $proj['start_date']) $errors[] = 'Actual completion must not precede start date.';
    if ($proj['actual_completion_date'] && $proj['status'] !== 'completed') $errors[] = 'Set the status to Completed before recording an actual completion date.';
    if ($proj['status'] === 'completed' && $proj['progress_percent'] < 100) $errors[] = 'A completed project must have 100% progress.';

    if (!$errors) {
        try {
            $fields = ['name' => $proj['name'], 'client_id' => $proj['client_id'] ?: null];
            foreach (['project_manager_id', 'build_type', 'square_meters', 'start_date', 'actual_completion_date'] as $optionalField) {
                if (in_array($optionalField, $pCols, true)) {
                    $value = $proj[$optionalField];
                    $fields[$optionalField] = ($value === '' || $value === 0) ? null : $value;
                }
            }
            if (in_array('location', $pCols))        $fields['location']        = $proj['location'] ?: null;
            if ($hasDesc)                            $fields['description']     = $proj['description'] ?: null;
            if (in_array('target_deadline', $pCols)) $fields['target_deadline'] = $proj['target_deadline'] ?: null;
            if ($hasBudget)                          $fields['budget']          = is_numeric($proj['budget']) ? $proj['budget'] : 0;
            if ($hasStatus)                          $fields['status']          = $proj['status'];
            if ($hasProg)                            $fields['progress_percent'] = $proj['progress_percent'];

            if ($isEdit) {
                $set = implode(', ', array_map(fn($k) => "`$k` = ?", array_keys($fields)));
                $sql = "UPDATE projects SET $set WHERE id = ?";
                $pdo->prepare($sql)->execute([...array_values($fields), $editId]);
                flash_set('success', 'Project updated.');
            } else {
                // array_keys() gives the column names, array_values() gives the params
                $cols = implode(', ', array_map(fn($k) => "`$k`", array_keys($fields)));
                $ph   = implode(', ', array_fill(0, count($fields), '?'));
                $sql  = "INSERT INTO projects ($cols) VALUES ($ph)";
                $pdo->prepare($sql)->execute(array_values($fields));
                flash_set('success', 'Project created.');
            }

            redirect('admin/projects.php');
        } catch (Exception $e) {
            $errors[] = 'Save failed: ' . $e->getMessage();
        }
    }
}

// ---- Only 4 statuses ----
$statusOptions = [
    'not_yet_commenced' => 'Not yet commenced',
    'active'            => 'In progress',
    'delayed'           => 'Delayed',
    'completed'         => 'Completed',
];

page_header($isEdit ? 'Edit project' : 'New project', 'projects');
?>
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/project-workspace.css?v=<?= (int)@filemtime(__DIR__ . '/../assets/css/project-workspace.css') ?>">
<div class="rg-project-workspace">
  <header class="rg-page-lead">
    <div>
      <a class="rg-back-link" href="<?= BASE_URL ?>/admin/projects.php"><i class="bi bi-arrow-left"></i> Back to projects</a>
      <p class="rg-section-eyebrow">PROJECT MANAGEMENT / <?= $isEdit ? 'EDIT PROJECT' : 'NEW PROJECT' ?></p>
      <h1><?= $isEdit ? 'Edit project details' : 'Create a construction project' ?></h1>
      <p><?= $isEdit ? 'Update project information, assignments and progress.' : 'Start with the essential details. You can update progress and completion information as the work advances.' ?></p>
    </div>
  </header>

  <?php if (!$clients): ?>
    <div class="rg-setup-alert" role="alert">
      <i class="bi bi-person-plus"></i>
      <div><strong>Create a client first</strong><p>Projects must be linked to a client. Your database currently has no client records, so you need to add one before creating the first project.</p></div>
      <a class="btn btn-brand" href="<?= BASE_URL ?>/admin/client_new.php"><i class="bi bi-plus-lg me-1"></i>Add client</a>
    </div>
  <?php endif; ?>

  <?php if ($errors): ?>
    <div class="alert alert-danger" role="alert"><strong>Review these details:</strong><ul class="mb-0 mt-2"><?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul></div>
  <?php endif; ?>

  <form method="post" autocomplete="off" class="rg-project-form">
    <?= csrf_field() ?>
    <section class="rg-form-panel">
      <div class="rg-form-panel-head"><span class="rg-panel-icon"><i class="bi bi-building"></i></span><div><h2>Project information</h2><p>Identify the project and the client it belongs to.</p></div></div>
      <div class="row g-3">
        <div class="col-12"><label class="form-label required" for="project-name">Project name</label><input id="project-name" type="text" name="name" class="form-control" maxlength="160" placeholder="e.g. Residential Project" required value="<?= e($proj['name']) ?>"></div>
        <div class="col-md-6"><label class="form-label required" for="project-client">Client</label><div class="rg-input-with-action"><select id="project-client" name="client_id" class="form-select" required <?= !$clients ? 'disabled' : '' ?>><option value="">Select a client with a portal account</option><?php foreach ($clients as $c): ?><option value="<?= (int)$c['id'] ?>" <?= (int)$proj['client_id'] === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['company_name']) ?></option><?php endforeach; ?></select><a class="rg-icon-link" href="<?=BASE_URL?>/admin/client_new.php" title="Add client" aria-label="Add a client"><i class="bi bi-person-plus"></i></a></div></div>
        <div class="col-md-6"><label class="form-label" for="project-location">Project location</label><input id="project-location" type="text" name="location" class="form-control" maxlength="255" placeholder="Enter project location" value="<?=e($proj['location'])?>"></div>
        <div class="col-md-6"><label class="form-label" for="project-type">Construction type</label><input id="project-type" type="text" name="build_type" class="form-control" maxlength="120" placeholder="e.g. Residential construction" value="<?=e($proj['build_type'])?>"></div>
        <div class="col-md-6"><label class="form-label" for="project-size">Estimated floor area (m²)</label><input id="project-size" type="number" name="square_meters" class="form-control" min="0" step="0.01" placeholder="e.g. 180" value="<?=e($proj['square_meters'])?>"></div>
        <?php if ($hasDesc): ?><div class="col-12"><label class="form-label" for="project-description">Project description</label><textarea id="project-description" name="description" rows="4" class="form-control" placeholder="Summarise the scope, building requirements and key objectives."><?=e($proj['description'])?></textarea></div><?php endif; ?>
      </div>
    </section>

    <section class="rg-form-panel">
      <div class="rg-form-panel-head"><span class="rg-panel-icon"><i class="bi bi-calendar3"></i></span><div><h2>Planning &amp; budget</h2><p>Set your intended schedule and assign a responsible manager.</p></div></div>
      <div class="row g-3">
        <div class="col-md-6"><label class="form-label" for="project-manager">Project manager</label><select id="project-manager" name="project_manager_id" class="form-select"><option value="">Assign later</option><?php foreach($managers as $m): ?><option value="<?= (int)$m['id'] ?>" <?= (int)$proj['project_manager_id'] === (int)$m['id'] ? 'selected' : '' ?>><?=e($m['full_name'])?></option><?php endforeach; ?></select><div class="form-text">Available administrators are listed here.</div></div>
        <?php if ($hasBudget): ?><div class="col-md-6"><label class="form-label" for="project-budget">Estimated budget (R)</label><input id="project-budget" type="number" name="budget" class="form-control" min="0" step="0.01" placeholder="e.g. 1500000" value="<?=e($proj['budget'])?>"></div><?php endif; ?>
        <div class="col-md-6"><label class="form-label" for="project-start">Planned start date</label><input id="project-start" type="date" name="start_date" class="form-control" value="<?= e($proj['start_date'] ? substr($proj['start_date'],0,10) : '') ?>"></div>
        <div class="col-md-6"><label class="form-label" for="project-deadline">Target completion date</label><input id="project-deadline" type="date" name="target_deadline" class="form-control" value="<?=e($proj['target_deadline'] ? substr($proj['target_deadline'],0,10) : '')?>"></div>
      </div>
    </section>

    <section class="rg-form-panel">
      <div class="rg-form-panel-head"><span class="rg-panel-icon"><i class="bi bi-bar-chart-line"></i></span><div><h2>Status &amp; progress</h2><p>For new projects, you can leave the initial status and progress at their defaults.</p></div></div>
      <div class="row g-3">
        <?php if ($hasStatus): ?><div class="col-md-6"><label class="form-label" for="project-status">Project status</label><select id="project-status" name="status" class="form-select"><?php foreach($statusOptions as $key=>$label): ?><option value="<?=e($key)?>" <?= $proj['status']===$key?'selected':'' ?>><?=e($label)?></option><?php endforeach; ?></select><div class="form-text">An in-progress project past its deadline is flagged as delayed.</div></div><?php endif; ?>
        <?php if ($hasProg): ?><div class="col-md-6"><label class="form-label" for="project-progress">Progress (%)</label><input id="project-progress" type="number" name="progress_percent" class="form-control" min="0" max="100" step="1" value="<?=e((string)$proj['progress_percent'])?>"></div><?php endif; ?>
        <?php if ($isEdit): ?><div class="col-md-6"><label class="form-label" for="project-actual">Actual completion date</label><input id="project-actual" type="date" name="actual_completion_date" class="form-control" value="<?=e($proj['actual_completion_date'] ? substr($proj['actual_completion_date'],0,10) : '')?>"><div class="form-text">Complete this field only after the project finishes.</div></div><?php else: ?><input type="hidden" name="actual_completion_date" value=""><?php endif; ?>
      </div>
    </section>

    <footer class="rg-form-actions"><a class="btn btn-outline-secondary" href="<?=BASE_URL?>/admin/projects.php">Cancel</a><button type="submit" class="btn btn-brand" <?= !$clients ? 'disabled' : '' ?>><i class="bi bi-check2-circle me-2"></i><?= $isEdit ? 'Save changes' : 'Create project' ?></button></footer>
  </form>
</div>
<?php page_footer(); ?>

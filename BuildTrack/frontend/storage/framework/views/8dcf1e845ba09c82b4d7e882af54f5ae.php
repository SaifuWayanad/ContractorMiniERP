<?php $__env->startSection('title', 'Project: ' . ($project['projectName'] ?? '')); ?>

<?php $__env->startSection('content'); ?>
<?php
    $purchaseItems = $purchases['data'] ?? $purchases['items'] ?? (is_array($purchases) ? array_values($purchases) : []);
    $expenseItems  = $expenses['data']  ?? $expenses['items']  ?? (is_array($expenses)  ? array_values($expenses)  : []);
    $paymentItems  = $payments['data']  ?? $payments['items']  ?? (is_array($payments)  ? array_values($payments)  : []);
    $projectId = $project['id'] ?? 0;
?>

<?php if($error): ?>
    <div class="alert alert-warning"><i class="bi bi-exclamation-triangle me-2"></i><?php echo e($error); ?></div>
<?php endif; ?>

<!-- Header -->
<div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-3">
    <div class="d-flex gap-2">
        <a href="<?php echo e(route('projects.index')); ?>" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left"></i></a>
        <a href="<?php echo e(route('projects.edit', $projectId)); ?>" class="btn btn-sm btn-outline-secondary"><i class="bi bi-pencil me-1"></i>Edit</a>
    </div>
    <form action="<?php echo e(route('projects.destroy', $projectId)); ?>" method="POST" class="delete-form" data-confirm-message="Are you sure you want to delete this project? All purchases, expenses and payments will also be removed.">
        <?php echo csrf_field(); ?>
        <?php echo method_field('DELETE'); ?>
        <button type="submit" class="btn btn-sm btn-outline-danger"><i class="bi bi-trash me-1"></i>Delete</button>
    </form>
</div>

<!-- Tabs -->
<ul class="nav nav-tabs mb-0" id="projectTabs">
    <li class="nav-item">
        <a class="nav-link active" data-bs-toggle="tab" href="#overview">Overview</a>
    </li>
    <li class="nav-item">
        <a class="nav-link" data-bs-toggle="tab" href="#purchases">Purchases <span class="badge bg-secondary"><?php echo e(count($purchaseItems)); ?></span></a>
    </li>
    <li class="nav-item">
        <a class="nav-link" data-bs-toggle="tab" href="#expenses">Expenses <span class="badge bg-secondary"><?php echo e(count($expenseItems)); ?></span></a>
    </li>
    <li class="nav-item">
        <a class="nav-link" data-bs-toggle="tab" href="#payments">Payments <span class="badge bg-secondary"><?php echo e(count($paymentItems)); ?></span></a>
    </li>
</ul>

<div class="tab-content card border-top-0 rounded-0 rounded-bottom">
    <!-- Overview Tab -->
    <div class="tab-pane fade show active p-3" id="overview">

        
        <?php if(!empty($summary)): ?>
        <?php
            $budget      = (float)($summary['budget'] ?? $project['budget'] ?? 0);
            $totalPurch  = (float)($summary['totalPurchases'] ?? 0);
            $totalExp    = (float)($summary['totalExpenses'] ?? 0);
            $balance     = isset($summary['outstandingAgainstBudget'])
                             ? (float)$summary['outstandingAgainstBudget']
                             : $budget - (float)($summary['totalReceived'] ?? 0);
        ?>
        <div class="row g-3 mb-4">
            <div class="col-12"><p class="text-muted small fw-semibold text-uppercase mb-0" style="letter-spacing:.05em;">Financial Summary</p></div>
            <?php if($budget > 0): ?>
            <div class="col-6 col-md-3">
                <div class="card kpi-card h-100" style="border-left-color:#3b82f6;">
                    <div class="card-body d-flex align-items-center gap-3 py-3 px-3">
                        <div class="kpi-icon" style="background:#eff6ff;color:#3b82f6;"><i class="bi bi-wallet2"></i></div>
                        <div><div class="kpi-label">Budget</div><div class="kpi-value"><?php echo e(number_format($budget, 2)); ?></div></div>
                    </div>
                </div>
            </div>
            <?php endif; ?>
            <div class="col-6 col-md-3">
                <div class="card kpi-card h-100" style="border-left-color:#0891b2;">
                    <div class="card-body d-flex align-items-center gap-3 py-3 px-3">
                        <div class="kpi-icon" style="background:#ecfeff;color:#0891b2;"><i class="bi bi-cart3"></i></div>
                        <div><div class="kpi-label">Purchases</div><div class="kpi-value"><?php echo e(number_format($totalPurch, 2)); ?></div></div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="card kpi-card h-100" style="border-left-color:#d97706;">
                    <div class="card-body d-flex align-items-center gap-3 py-3 px-3">
                        <div class="kpi-icon" style="background:#fffbeb;color:#d97706;"><i class="bi bi-receipt"></i></div>
                        <div><div class="kpi-label">Expenses</div><div class="kpi-value"><?php echo e(number_format($totalExp, 2)); ?></div></div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="card kpi-card h-100" style="border-left-color:<?php echo e($balance <= 0 ? '#16a34a' : '#dc2626'); ?>;">
                    <div class="card-body d-flex align-items-center gap-3 py-3 px-3">
                        <div class="kpi-icon" style="background:<?php echo e($balance <= 0 ? '#f0fdf4' : '#fef2f2'); ?>;color:<?php echo e($balance <= 0 ? '#16a34a' : '#dc2626'); ?>;"><i class="bi bi-<?php echo e($balance <= 0 ? 'check-circle' : 'hourglass-split'); ?>"></i></div>
                        <div><div class="kpi-label">Balance Due</div><div class="kpi-value" style="color:<?php echo e($balance <= 0 ? '#16a34a' : '#dc2626'); ?>;"><?php echo e(number_format($balance, 2)); ?></div></div>
                    </div>
                </div>
            </div>
        </div>
        <hr class="my-3">
        <?php endif; ?>

        
        <h6 class="text-muted fw-semibold mb-3">Project Details</h6>
        <div class="row g-3">
            <div class="col-md-6">
                <dl class="row mb-0">
                    <dt class="col-sm-4 text-muted">Name</dt>
                    <dd class="col-sm-8 fw-semibold"><?php echo e($project['projectName'] ?? '—'); ?></dd>

                    <dt class="col-sm-4 text-muted">Customer</dt>
                    <dd class="col-sm-8">
                        <?php if(!empty($project['customerId'])): ?>
                            <a href="<?php echo e(route('customers.show', $project['customerId'])); ?>" class="text-body text-decoration-none" style="color:#374151!important;"><?php echo e($project['customerName'] ?? ($project['customer']['name'] ?? '—')); ?></a>
                        <?php else: ?>
                            <?php echo e($project['customerName'] ?? '—'); ?>

                        <?php endif; ?>
                    </dd>

                    <dt class="col-sm-4 text-muted">Location</dt>
                    <dd class="col-sm-8"><?php echo e($project['locationName'] ?? ($project['location']['name'] ?? '—')); ?></dd>

                    <dt class="col-sm-4 text-muted">Address</dt>
                    <dd class="col-sm-8"><?php echo e($project['projectAddress'] ?? '—'); ?></dd>

                    <dt class="col-sm-4 text-muted">Status</dt>
                    <dd class="col-sm-8">
                        <?php $archived = $project['isArchived'] ?? false; ?>
                        <span class="badge <?php echo e($archived ? 'bg-secondary' : 'bg-primary'); ?>">
                            <?php echo e($archived ? 'Archived' : 'Active'); ?>

                        </span>
                    </dd>

                    <?php if(!empty($project['assignedUserName'])): ?>
                    <dt class="col-sm-4 text-muted">Assigned Contractor</dt>
                    <dd class="col-sm-8"><?php echo e($project['assignedUserName']); ?></dd>
                    <?php endif; ?>
                </dl>
            </div>
            <div class="col-md-6">
                <dl class="row mb-0">
                    <dt class="col-sm-4 text-muted">Budget</dt>
                    <dd class="col-sm-8"><?php echo e(isset($project['budget']) ? number_format((float)$project['budget'], 2) : '—'); ?></dd>

                    <dt class="col-sm-4 text-muted">Start Date</dt>
                    <dd class="col-sm-8"><?php echo e(isset($project['startDate']) ? date('d M Y', strtotime($project['startDate'])) : '—'); ?></dd>

                    <dt class="col-sm-4 text-muted">End Date</dt>
                    <dd class="col-sm-8"><?php echo e(isset($project['endDate']) ? date('d M Y', strtotime($project['endDate'])) : '—'); ?></dd>

                    <?php if(!empty($project['description'])): ?>
                    <dt class="col-sm-4 text-muted">Description</dt>
                    <dd class="col-sm-8"><?php echo e($project['description']); ?></dd>
                    <?php endif; ?>
                </dl>
            </div>
        </div>
    </div>

    <!-- Purchases Tab -->
    <div class="tab-pane fade" id="purchases">
        <div class="p-3 border-bottom d-flex justify-content-between align-items-center">
            <h6 class="mb-0">Purchases</h6>
            <a href="<?php echo e(route('purchases.create', ['projectId' => $projectId])); ?>" class="btn btn-sm btn-primary">
                <i class="bi bi-plus-circle me-1"></i>Add Purchase
            </a>
        </div>
        <?php if(empty($purchaseItems)): ?>
            <div class="empty-state"><i class="bi bi-cart3 d-block"></i><p>No purchases yet.</p></div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead><tr><th>Date</th><th>Product</th><th class="text-end">Qty</th><th class="text-end">Unit Rate</th><th class="text-end">Total</th><th class="text-center"></th></tr></thead>
                    <tbody>
                        <?php $__currentLoopData = $purchaseItems; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $p): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <tr>
                            <td><?php echo e(isset($p['purchaseDate']) ? date('d M Y', strtotime($p['purchaseDate'])) : (isset($p['date']) ? date('d M Y', strtotime($p['date'])) : '—')); ?></td>
                            <td><?php echo e($p['productName'] ?? ($p['product']['name'] ?? '—')); ?></td>
                            <td class="text-end"><?php echo e($p['quantity'] ?? '—'); ?></td>
                            <td class="text-end"><?php echo e(isset($p['unitAmount']) ? number_format((float)$p['unitAmount'], 2) : '—'); ?></td>
                            <td class="text-end fw-semibold"><?php echo e(isset($p['lineTotal']) ? number_format((float)$p['lineTotal'], 2) : (isset($p['quantity'], $p['unitAmount']) ? number_format((float)$p['quantity'] * (float)$p['unitAmount'], 2) : '—')); ?></td>
                            <td class="text-center">
                                <a href="<?php echo e(route('purchases.edit', $p['id'])); ?>" class="btn-action" title="Edit"><i class="bi bi-pencil"></i></a>
                            </td>
                        </tr>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <!-- Expenses Tab -->
    <div class="tab-pane fade" id="expenses">
        <div class="p-3 border-bottom d-flex justify-content-between align-items-center">
            <h6 class="mb-0">Expenses</h6>
            <a href="<?php echo e(route('expenses.create', ['projectId' => $projectId])); ?>" class="btn btn-sm btn-primary">
                <i class="bi bi-plus-circle me-1"></i>Add Expense
            </a>
        </div>
        <?php if(empty($expenseItems)): ?>
            <div class="empty-state"><i class="bi bi-receipt d-block"></i><p>No expenses yet.</p></div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead><tr><th>Date</th><th>Heading</th><th class="text-end">Amount</th><th class="text-center"></th></tr></thead>
                    <tbody>
                        <?php $__currentLoopData = $expenseItems; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $e): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <tr>
                            <td><?php echo e(isset($e['expenseDate']) ? date('d M Y', strtotime($e['expenseDate'])) : (isset($e['date']) ? date('d M Y', strtotime($e['date'])) : '—')); ?></td>
                            <td><?php echo e($e['expenseHeading'] ?? '—'); ?></td>
                            <td class="text-end"><?php echo e(isset($e['amount']) ? number_format((float)$e['amount'], 2) : '—'); ?></td>
                            <td class="text-center">
                                <a href="<?php echo e(route('expenses.edit', $e['id'])); ?>" class="btn-action" title="Edit"><i class="bi bi-pencil"></i></a>
                            </td>
                        </tr>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <!-- Payments Tab -->
    <div class="tab-pane fade" id="payments">
        <div class="p-3 border-bottom d-flex justify-content-between align-items-center">
            <h6 class="mb-0">Payments Received</h6>
            <a href="<?php echo e(route('payments.create', ['projectId' => $projectId])); ?>" class="btn btn-sm btn-primary">
                <i class="bi bi-plus-circle me-1"></i>Add Payment
            </a>
        </div>
        <?php if(empty($paymentItems)): ?>
            <div class="empty-state"><i class="bi bi-credit-card d-block"></i><p>No payments yet.</p></div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead><tr><th>Date</th><th class="text-end">Amount</th><th>Method</th><th class="text-center"></th></tr></thead>
                    <tbody>
                        <?php $__currentLoopData = $paymentItems; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $p): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <tr>
                            <td><?php echo e(isset($p['paymentDate']) ? date('d M Y', strtotime($p['paymentDate'])) : (isset($p['date']) ? date('d M Y', strtotime($p['date'])) : '—')); ?></td>
                            <td class="text-end"><?php echo e(isset($p['amountReceived']) ? number_format((float)$p['amountReceived'], 2) : '—'); ?></td>
                            <td><?php echo e($p['paymentMethod'] ?? '—'); ?></td>
                            <td class="text-center">
                                <a href="<?php echo e(route('payments.edit', $p['id'])); ?>" class="btn-action" title="Edit"><i class="bi bi-pencil"></i></a>
                            </td>
                        </tr>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

</div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH /Users/thasna/Personal/BuildTrack/frontend/resources/views/projects/show.blade.php ENDPATH**/ ?>
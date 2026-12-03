<?php $__env->startSection('title', 'Outstanding Report'); ?>

<?php $__env->startSection('content'); ?>
<?php
    $items      = $report['items']  ?? [];
    $totals     = $report['totals'] ?? [];
    $pagination = ['total' => $report['total'] ?? 0, 'page' => $report['page'] ?? 1, 'pageSize' => $report['pageSize'] ?? 20];

    $customerList = $customers['data'] ?? $customers['items'] ?? (is_array($customers) ? array_values($customers) : []);
    $projectList  = $projects['data']  ?? $projects['items']  ?? (is_array($projects)  ? array_values($projects)  : []);
    $locationList = $locations['data'] ?? $locations['items'] ?? (is_array($locations) ? array_values($locations) : []);

    $hasAnyFilter = array_filter([request('customerId'), request('projectId'), request('search')]) !== [];

    $kpiCards = [
        [
            'label'       => 'Total Budget',
            'value'       => $totals['totalBudget']      ?? 0,
            'icon'        => 'bi-wallet2',
            'accent'      => '#3b82f6',
            'card_bg'     => '#eff6ff',
            'icon_bg'     => '#dbeafe',
            'icon_color'  => '#2563eb',
        ],
        [
            'label'       => 'Total Purchases',
            'value'       => $totals['totalPurchases']   ?? 0,
            'icon'        => 'bi-cart3',
            'accent'      => '#0891b2',
            'card_bg'     => '#ecfeff',
            'icon_bg'     => '#cffafe',
            'icon_color'  => '#0e7490',
        ],
        [
            'label'       => 'Total Expenses',
            'value'       => $totals['totalExpenses']    ?? 0,
            'icon'        => 'bi-receipt',
            'accent'      => '#d97706',
            'card_bg'     => '#fffbeb',
            'icon_bg'     => '#fef3c7',
            'icon_color'  => '#b45309',
        ],
        [
            'label'       => 'Total Cost',
            'value'       => $totals['totalProjectCost'] ?? 0,
            'icon'        => 'bi-calculator',
            'accent'      => '#dc2626',
            'card_bg'     => '#fef2f2',
            'icon_bg'     => '#fee2e2',
            'icon_color'  => '#b91c1c',
        ],
        [
            'label'       => 'Total Payment Received',
            'value'       => $totals['totalReceived']    ?? 0,
            'icon'        => 'bi-check-circle',
            'accent'      => '#16a34a',
            'card_bg'     => '#f0fdf4',
            'icon_bg'     => '#dcfce7',
            'icon_color'  => '#15803d',
        ],
        [
            'label'       => 'Total Balance Pending',
            'value'       => ($totals['totalBudget'] ?? 0) - ($totals['totalReceived'] ?? 0),
            'icon'        => 'bi-hourglass-split',
            'accent'      => '#64748b',
            'card_bg'     => '#f8fafc',
            'icon_bg'     => '#e2e8f0',
            'icon_color'  => '#475569',
        ],
    ];
?>


<div class="row g-3 mb-3">
    <?php $__currentLoopData = $kpiCards; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $kpi): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
    <div class="col-12 col-sm-6 col-md-4">
        <div class="card kpi-card h-100" style="border-left: 3px solid <?php echo e($kpi['accent']); ?>;background:<?php echo e($kpi['card_bg']); ?>;">
            <div class="card-body d-flex align-items-center gap-3 py-3 px-3">
                <div class="kpi-icon" style="background:<?php echo e($kpi['icon_bg']); ?>;color:<?php echo e($kpi['icon_color']); ?>;">
                    <i class="bi <?php echo e($kpi['icon']); ?>"></i>
                </div>
                <div class="min-w-0">
                    <div class="kpi-label"><?php echo e($kpi['label']); ?></div>
                    <div class="kpi-value"><?php echo e(number_format((float)$kpi['value'], 2)); ?></div>
                </div>
            </div>
        </div>
    </div>
    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
</div>


<div class="filter-toolbar mb-3">
    <?php if($error): ?>
        <div class="alert alert-warning mb-2 py-2"><i class="bi bi-exclamation-triangle me-2"></i><?php echo e($error); ?></div>
    <?php endif; ?>
    <form method="GET" action="<?php echo e(route('reports.outstanding')); ?>" id="reportFilterForm">
        <div class="row g-2 align-items-end">
            <div class="col-12 col-sm-6 col-md-3">
                <label class="form-label mb-1">Search</label>
                <div class="input-group input-group-sm">
                    <span class="input-group-text bg-white"><i class="bi bi-search text-muted" style="font-size:.8rem;"></i></span>
                    <input type="text" name="search" class="form-control form-control-sm border-start-0 ps-0"
                        placeholder="Project or customer…" value="<?php echo e(request('search')); ?>">
                </div>
            </div>
            <div class="col-12 col-sm-6 col-md-3">
                <label class="form-label mb-1">Customer</label>
                <div class="cs-wrapper" id="customerFilterWrapper">
                    <div class="cs-trigger" tabindex="0" style="min-height:31px;padding:0.3rem 0.75rem;font-size:0.875rem;">
                        <span class="cs-value cs-placeholder">All Customers</span>
                        <i class="bi bi-chevron-down cs-arrow"></i>
                    </div>
                    <div class="cs-panel">
                        <div class="cs-search-wrap"><i class="bi bi-search"></i><input type="text" class="cs-search" placeholder="Search..."></div>
                        <div class="cs-list">
                            <div class="cs-item" data-value="">All Customers</div>
                            <?php $__empty_1 = true; $__currentLoopData = $customerList; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $c): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                                <div class="cs-item" data-value="<?php echo e($c['id'] ?? ''); ?>"><?php echo e($c['customerName'] ?? ''); ?></div>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                                <div class="cs-item no-data">No customers</div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <input type="hidden" name="customerId" id="customerFilterInput" value="<?php echo e(request('customerId')); ?>">
                </div>
            </div>
            <div class="col-12 col-sm-6 col-md-3">
                <label class="form-label mb-1">Project</label>
                <div class="cs-wrapper" id="projectFilterWrapper">
                    <div class="cs-trigger" tabindex="0" style="min-height:31px;padding:0.3rem 0.75rem;font-size:0.875rem;">
                        <span class="cs-value cs-placeholder">All Projects</span>
                        <i class="bi bi-chevron-down cs-arrow"></i>
                    </div>
                    <div class="cs-panel">
                        <div class="cs-search-wrap"><i class="bi bi-search"></i><input type="text" class="cs-search" placeholder="Search..."></div>
                        <div class="cs-list">
                            <div class="cs-item" data-value="">All Projects</div>
                            <?php $__empty_1 = true; $__currentLoopData = $projectList; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $p): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                                <div class="cs-item" data-value="<?php echo e($p['id'] ?? ''); ?>"><?php echo e($p['projectName'] ?? ''); ?></div>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                                <div class="cs-item no-data">No projects</div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <input type="hidden" name="projectId" id="projectFilterInput" value="<?php echo e(request('projectId')); ?>">
                </div>
            </div>
            <?php if($hasAnyFilter): ?>
            <div class="col-auto d-flex align-items-end">
                <a href="<?php echo e(route('reports.outstanding')); ?>" class="btn btn-outline-secondary btn-sm">
                    <i class="bi bi-x-circle me-1"></i>Reset
                </a>
            </div>
            <?php endif; ?>
        </div>
    </form>
</div>


<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center py-2 px-3">
        <div class="d-flex align-items-center gap-2">
            <i class="bi bi-graph-up-arrow text-primary"></i>
            <span class="fw-semibold" style="color:#1a3a5c;font-size:.95rem;">Project Outstanding Report</span>
            <?php if($pagination['total'] > 0): ?>
                <span class="badge rounded-pill" style="background:#e2e8f0;color:#475569;font-weight:500;font-size:.72rem;">
                    <?php echo e($pagination['total']); ?> <?php echo e(Str::plural('project', $pagination['total'])); ?>

                </span>
            <?php endif; ?>
        </div>
        <button onclick="window.print()" class="btn btn-sm btn-outline-secondary d-flex align-items-center gap-1">
            <i class="bi bi-printer"></i><span class="d-none d-sm-inline">Print</span>
        </button>
    </div>

    <?php if(empty($items)): ?>
        <div class="empty-state">
            <i class="bi bi-graph-up-arrow d-block"></i>
            <p>No projects found<?php echo e($hasAnyFilter ? ' matching the selected filters' : ''); ?>.</p>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover report-table mb-0" id="reportTable">
                <thead>
                    <tr>
                        <th style="min-width:140px;">Project</th>
                        <th style="min-width:120px;">Customer</th>
                        <th style="min-width:100px;">Location</th>
                        <th class="text-end" style="min-width:100px;">Budget</th>
                        <th class="text-end" style="min-width:100px;">Purchases</th>
                        <th class="text-end" style="min-width:100px;">Expenses</th>
                        <th class="text-end" style="min-width:105px;">Total Cost</th>
                        <th class="text-end" style="min-width:115px;">Payments Recv'd</th>
                        <th class="text-end" style="min-width:105px;">Balance Due</th>
                        <th class="text-center" style="min-width:70px;">View</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $__currentLoopData = $items; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $row): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <?php
                        $balance = isset($row['balanceDue']) ? (float)$row['balanceDue'] : null;
                        $balancePositive = $balance !== null && $balance > 0.005;
                    ?>
                    <tr>
                        <td>
                            <a href="<?php echo e(route('projects.show', $row['projectId'])); ?>"
                               class="fw-semibold text-decoration-none project-link">
                                <?php echo e($row['projectName'] ?? '—'); ?>

                            </a>
                        </td>
                        <td class="text-secondary">
                            <?php if(!empty($row['customerId'])): ?>
                                <a href="<?php echo e(route('customers.show', $row['customerId'])); ?>"
                                   class="text-decoration-none text-secondary">
                                    <?php echo e($row['customerName'] ?? '—'); ?>

                                </a>
                            <?php else: ?>
                                <?php echo e($row['customerName'] ?? '—'); ?>

                            <?php endif; ?>
                        </td>
                        <td class="text-secondary"><?php echo e($row['locationName'] ?? '—'); ?></td>
                        <td class="text-end num-cell">
                            <?php echo e(isset($row['budget']) ? number_format((float)$row['budget'], 2) : '—'); ?>

                        </td>
                        <td class="text-end num-cell">
                            <a href="<?php echo e(route('purchases.index', ['projectId' => $row['projectId']])); ?>"
                               class="text-decoration-none text-secondary">
                                <?php echo e(number_format((float)($row['totalPurchases'] ?? 0), 2)); ?>

                            </a>
                        </td>
                        <td class="text-end num-cell">
                            <a href="<?php echo e(route('expenses.index', ['projectId' => $row['projectId']])); ?>"
                               class="text-decoration-none text-secondary">
                                <?php echo e(number_format((float)($row['totalExpenses'] ?? 0), 2)); ?>

                            </a>
                        </td>
                        <td class="text-end num-cell fw-semibold" style="color:#1a3a5c;">
                            <?php echo e(number_format((float)($row['totalProjectCost'] ?? 0), 2)); ?>

                        </td>
                        <td class="text-end num-cell">
                            <a href="<?php echo e(route('payments.index', ['projectId' => $row['projectId']])); ?>"
                               class="text-decoration-none" style="color:#16a34a;">
                                <?php echo e(number_format((float)($row['totalReceived'] ?? 0), 2)); ?>

                            </a>
                        </td>
                        <td class="text-end num-cell fw-semibold
                            <?php echo e($balancePositive ? 'balance-due-positive' : 'balance-due-zero'); ?>">
                            <?php echo e($balance !== null ? number_format($balance, 2) : '—'); ?>

                        </td>
                        <td class="text-center">
                            <a href="<?php echo e(route('projects.show', $row['projectId'])); ?>"
                               class="btn btn-sm btn-icon-ghost" title="View Project">
                                <i class="bi bi-eye"></i>
                            </a>
                        </td>
                    </tr>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </tbody>
            </table>
        </div>

        <?php echo $__env->make('_partials.pagination', ['pagination' => ['total' => $pagination['total'], 'currentPage' => $pagination['page'], 'pageSize' => $pagination['pageSize'], 'totalPages' => (int)ceil($pagination['total'] / $pagination['pageSize'])]], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
    <?php endif; ?>
</div>

<?php $__env->stopSection(); ?>

<?php $__env->startSection('scripts'); ?>
<style>
/* ── Filter toolbar ── */
.filter-toolbar {
    background: #fff;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    padding: 0.75rem 1rem;
    box-shadow: 0 1px 3px rgba(0,0,0,0.04);
}
.filter-toolbar .form-label {
    font-size: 0.72rem; font-weight: 600; text-transform: uppercase;
    letter-spacing: 0.05em; color: #94a3b8; margin-bottom: 0.3rem;
}
.filter-toolbar .input-group-text {
    border-color: #ced4da; border-right: none; border-radius: 6px 0 0 6px;
    font-size: 0.85rem; padding-right: 0.4rem;
}
.filter-toolbar .form-control {
    border-left: none; padding-left: 0 !important;
}
.filter-toolbar .form-control:focus { border-left: none; }

/* ── Report table ── */
.report-table { font-size: 0.875rem; }
.report-table thead th {
    background-color: #f8fafc !important;
    color: #64748b !important;
    font-size: 0.7rem !important;
    letter-spacing: 0.06em;
    text-transform: uppercase !important;
    font-weight: 700;
    border-bottom: 1px solid #e2e8f0;
    padding: 0.65rem 0.75rem;
    white-space: nowrap;
}
.report-table tbody td {
    padding: 0.6rem 0.75rem;
    vertical-align: middle;
    border-color: #f1f5f9;
    font-size: 0.875rem;
    color: #374151;
}
.report-table tbody tr:hover td { background-color: #f8fafc; }
.num-cell { font-variant-numeric: tabular-nums; font-feature-settings: "tnum"; }
.project-link { color: #1a3a5c; }
.project-link:hover { color: #2a5080; text-decoration: underline !important; }
.balance-due-positive { color: #dc2626; }
.balance-due-zero { color: #16a34a; }

/* ── Ghost icon button ── */
.btn-icon-ghost {
    padding: 0.25rem 0.5rem;
    border: 1px solid #e2e8f0;
    border-radius: 6px;
    background: transparent;
    color: #64748b;
    font-size: 0.85rem;
    transition: background 0.15s, border-color 0.15s, color 0.15s;
}
.btn-icon-ghost:hover {
    background: #f1f5f9;
    border-color: #cbd5e1;
    color: #1a3a5c;
}

/* ── Print ── */
@media print {
    #sidebar, #topbar, .filter-toolbar, .btn, nav { display: none !important; }
    body, #main-wrapper { margin: 0 !important; }
    .card { box-shadow: none !important; border: 1px solid #dee2e6 !important; }
    .kpi-card { border: 1px solid #dee2e6 !important; page-break-inside: avoid; }
}
</style>

<script>
new CustomSelect('customerFilterWrapper');
new CustomSelect('projectFilterWrapper');

const filterForm = document.getElementById('reportFilterForm');

// Auto-submit when custom select changes (CustomSelect dispatches 'change' on hidden input)
document.getElementById('customerFilterInput').addEventListener('change', () => filterForm.submit());
document.getElementById('projectFilterInput').addEventListener('change', () => filterForm.submit());

// Auto-submit on search with debounce
let searchTimer;
document.querySelector('input[name="search"]').addEventListener('input', function () {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => filterForm.submit(), 500);
});
</script>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH /Users/thasna/Personal/BuildTrack/frontend/resources/views/reports/outstanding.blade.php ENDPATH**/ ?>
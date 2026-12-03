<?php $__env->startSection('title', 'Customer: ' . ($customer['customerName'] ?? '')); ?>

<?php $__env->startSection('content'); ?>
<?php
    $projectItems = $projects['data'] ?? $projects['items'] ?? (is_array($projects) ? array_values($projects) : []);
?>

<?php if($error): ?>
    <div class="alert alert-warning"><i class="bi bi-exclamation-triangle me-2"></i><?php echo e($error); ?></div>
<?php endif; ?>

<div class="row g-3">
    <div class="col-lg-4">
        <div class="card">
            <div class="card-header d-flex align-items-center gap-2">
                <a href="<?php echo e(route('customers.index')); ?>" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left"></i></a>
                <span><i class="bi bi-person me-2"></i>Customer Details</span>
            </div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-4 text-muted">Name</dt>
                    <dd class="col-sm-8 fw-semibold"><?php echo e($customer['customerName'] ?? '—'); ?></dd>

                    <dt class="col-sm-4 text-muted">Phone</dt>
                    <dd class="col-sm-8"><?php echo e($customer['phoneNumber'] ?? '—'); ?></dd>

                    <dt class="col-sm-4 text-muted">Location</dt>
                    <dd class="col-sm-8"><?php echo e($customer['locationName'] ?? '—'); ?></dd>

                    <dt class="col-sm-4 text-muted">Address</dt>
                    <dd class="col-sm-8"><?php echo e($customer['address'] ?? '—'); ?></dd>

                    <?php if(!empty($customer['notes'])): ?>
                    <dt class="col-sm-4 text-muted">Notes</dt>
                    <dd class="col-sm-8"><?php echo e($customer['notes']); ?></dd>
                    <?php endif; ?>
                </dl>
            </div>
            <div class="card-footer d-flex gap-2">
                <a href="<?php echo e(route('customers.edit', $customer['id'] ?? 0)); ?>" class="btn btn-outline-primary btn-sm">
                    <i class="bi bi-pencil me-1"></i>Edit
                </a>
                <form action="<?php echo e(route('customers.destroy', $customer['id'] ?? 0)); ?>" method="POST" class="d-inline" onsubmit="return confirm('Delete this customer?')">
                    <?php echo csrf_field(); ?>
                    <?php echo method_field('DELETE'); ?>
                    <button type="submit" class="btn btn-outline-danger btn-sm"><i class="bi bi-trash me-1"></i>Delete</button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-kanban me-2"></i>Projects</span>
                <a href="<?php echo e(route('projects.create')); ?>" class="btn btn-sm btn-primary">
                    <i class="bi bi-plus-circle me-1"></i>New Project
                </a>
            </div>
            <div class="card-body p-0">
                <?php if(empty($projectItems)): ?>
                    <div class="empty-state">
                        <i class="bi bi-kanban d-block"></i>
                        <p>No projects linked to this customer.</p>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead>
                                <tr>
                                    <th>Name</th>
                                    <th>Location</th>
                                    <th>Start Date</th>
                                    <th>Budget</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php $__currentLoopData = $projectItems; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $project): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <tr>
                                    <td class="fw-semibold"><?php echo e($project['projectName'] ?? '—'); ?></td>
                                    <td><?php echo e($project['locationName'] ?? '—'); ?></td>
                                    <td><?php echo e(isset($project['startDate']) ? substr($project['startDate'], 0, 10) : '—'); ?></td>
                                    <td><?php echo e(isset($project['budget']) ? number_format((float)$project['budget'], 2) : '—'); ?></td>
                                    <td>
                                        <a href="<?php echo e(route('projects.show', $project['id'])); ?>" class="btn btn-sm btn-outline-primary">View</a>
                                    </td>
                                </tr>
                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH /Users/thasna/Personal/BuildTrack/frontend/resources/views/customers/show.blade.php ENDPATH**/ ?>
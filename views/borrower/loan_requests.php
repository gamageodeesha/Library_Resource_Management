<div class="page-head">
    <div>
        <h1 class="page-title">My loan requests</h1>
        <p class="page-sub">Follow the status of the resources you asked to borrow. Staff approve or reject each request.</p>
    </div>
    <a href="<?= e(route('borrower/browse')) ?>" class="btn btn-navy"><i class="bi bi-search"></i> Browse resources</a>
</div>

<div class="row g-3">

    <!-- My requests -->
    <div class="col-12 col-xl-7">
        <div class="card-box" style="height:auto">
            <h2 class="card-title-text">Your loan requests</h2>
            <p class="card-sub"><?= e($_SESSION['full_name']) ?></p>

            <ul class="nav nav-tabs mb-3">
                <li class="nav-item"><a class="nav-link <?= $tab === 'all' ? 'active' : '' ?>" href="<?= e(self_url(['tab' => 'all'])) ?>">All (<?= (int)$counts['total'] ?>)</a></li>
                <li class="nav-item"><a class="nav-link <?= $tab === 'pending' ? 'active' : '' ?>" href="<?= e(self_url(['tab' => 'pending'])) ?>">Pending (<?= (int)$counts['pending'] ?>)</a></li>
                <li class="nav-item"><a class="nav-link <?= $tab === 'approved' ? 'active' : '' ?>" href="<?= e(self_url(['tab' => 'approved'])) ?>">Approved (<?= (int)$counts['approved'] ?>)</a></li>
                <li class="nav-item"><a class="nav-link <?= $tab === 'rejected' ? 'active' : '' ?>" href="<?= e(self_url(['tab' => 'rejected'])) ?>">Rejected (<?= (int)$counts['rejected'] ?>)</a></li>
            </ul>

            <?php if (count($requests) === 0): ?>
                <p class="text-muted mb-0">You have no loan requests here yet. Find a resource in
                    <a href="<?= e(route('borrower/browse')) ?>">Browse Resources</a> and choose <strong>Request this loan</strong>.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="simple-table">
                        <thead>
                            <tr><th>Request / resource</th><th>Submitted</th><th>Status</th><th>Decision</th></tr>
                        </thead>
                        <tbody>
                        <?php foreach ($requests as $row): ?>
                            <?php $colour = ['pending' => 'amber', 'approved' => 'green', 'rejected' => 'red'][$row['status']]; ?>
                            <tr <?= $row['request_id'] == $selected_id ? 'style="background:#F8FAFC"' : '' ?>>
                                <td>
                                    <span class="row-title"><?= e($row['title']) ?></span>
                                    <span class="row-sub">LR<?= (int)$row['request_id'] ?> · <?= e($row['resource_code']) ?></span>
                                    <a href="<?= e(self_url(['tab' => $tab, 'id' => (int)$row['request_id']])) ?>" style="font-size:0.78rem">View request</a>
                                </td>
                                <td><?= format_date($row['submitted_at']) ?></td>
                                <td><?= badge(ucfirst($row['status']), $colour) ?></td>
                                <td><?= $row['status'] === 'pending' ? 'Awaiting review' : format_date($row['decided_at']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
            <p class="text-muted mt-3 mb-0" style="font-size:0.75rem">Only your own requests are shown.</p>
        </div>

        <div class="card-box mt-3" style="height:auto">
            <h2 class="card-title-text">Your loan limit</h2>
            <p class="card-sub">You can have at most <?= (int)$max_active ?> active loans and loan requests at the same time.</p>
            <div class="kv"><span>Places used</span><span><?= (int)$slots_used ?> of <?= (int)$max_active ?></span></div>
            <div class="row g-3 mt-1">
                <div class="col-md-4"><?= badge('Pending', 'amber') ?><div class="text-muted mt-1" style="font-size:0.78rem">Waiting for staff.</div></div>
                <div class="col-md-4"><?= badge('Approved', 'green') ?><div class="text-muted mt-1" style="font-size:0.78rem">The loan was created.</div></div>
                <div class="col-md-4"><?= badge('Rejected', 'red') ?><div class="text-muted mt-1" style="font-size:0.78rem">No loan was created.</div></div>
            </div>
        </div>
    </div>

    <!-- Selected request (read-only) -->
    <div class="col-12 col-xl-5">
        <?php if ($selected): ?>
            <?php $lr = 'LR' . $selected['request_id']; ?>
            <div class="card-box" style="height:auto">
                <h2 class="card-title-text">Loan request</h2>
                <p class="card-sub"><?= e($lr) ?> · <?= ucfirst($selected['status']) ?> · Read-only</p>

                <h3 class="card-title-text" style="font-size:1.1rem"><?= e($selected['title']) ?></h3>
                <div class="text-muted mb-2"><?= e($selected['author']) ?></div>
                <div class="kv"><span>Resource ID</span><span><?= e($selected['resource_code']) ?></span></div>
                <div class="kv"><span>Location</span><span>Shelf <?= e($selected['location']) ?></span></div>
                <div class="kv"><span>Submitted</span><span><?= format_date($selected['submitted_at']) ?></span></div>

                <?php if ($selected['status'] === 'pending'): ?>
                    <div class="info-box info-warning">
                        <strong><i class="bi bi-hourglass-split"></i> Request submitted on <?= format_date($selected['submitted_at']) ?></strong>
                        Staff will review <?= e($lr) ?>. Nothing is loaned to you until it is approved.
                    </div>
                <?php elseif ($selected['status'] === 'approved'): ?>
                    <div class="info-box" style="background:#F0FDF4;color:#166534;border:1px solid #BBF7D0">
                        <strong><i class="bi bi-check-circle"></i> Approved on <?= format_date($selected['decided_at']) ?></strong>
                        Loan LN<?= str_pad($selected['loan_id'], 4, '0', STR_PAD_LEFT) ?> was created. Please collect it at the library desk.
                        Due back on <?= format_date($selected['loan_due']) ?>.
                        <?= $selected['decision_note'] ? '<br>Staff note: ' . e($selected['decision_note']) : '' ?>
                    </div>
                <?php else: ?>
                    <div class="info-box info-danger">
                        <strong><i class="bi bi-x-circle"></i> Rejected on <?= format_date($selected['decided_at']) ?></strong>
                        No loan was created.
                        <?= $selected['decision_note'] ? '<br>Reason: ' . e($selected['decision_note']) : '' ?>
                    </div>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="card-box" style="height:auto">
                <h2 class="card-title-text">Loan request</h2>
                <p class="text-muted mt-2 mb-0">Choose <strong>View request</strong> to see the details of one of your requests.</p>
            </div>
        <?php endif; ?>
    </div>
</div>
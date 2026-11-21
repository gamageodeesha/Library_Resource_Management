<div class="page-head">
    <div>
        <h1 class="page-title">Manage resources</h1>
        <p class="page-sub">Maintain your catalogue and see what's available at a glance.</p>
    </div>
    <a href="<?= e(route('staff/resource_form')) ?>" class="btn btn-navy"><i class="bi bi-plus-lg"></i> Add resource</a>
</div>

<div class="card-box">

    <!-- Tabs -->
    <ul class="nav nav-tabs mb-3">
        <li class="nav-item"><a class="nav-link <?= $tab === 'all' ? 'active' : '' ?>" href="<?= e(self_url(['tab' => 'all'])) ?>">All resources (<?= $total ?>)</a></li>
        <li class="nav-item"><a class="nav-link <?= $tab === 'available' ? 'active' : '' ?>" href="<?= e(self_url(['tab' => 'available'])) ?>">Available (<?= $available ?>)</a></li>
        <li class="nav-item"><a class="nav-link <?= $tab === 'on_loan' ? 'active' : '' ?>" href="<?= e(self_url(['tab' => 'on_loan'])) ?>">On loan (<?= $on_loan ?>)</a></li>
    </ul>

    <!-- Search and filters -->
    <form method="get" class="row g-2 mb-3">
        <?= route_field() ?>
        <input type="hidden" name="tab" value="<?= e($tab) ?>">
        <div class="col-12 col-md-6">
            <input type="text" name="q" class="form-control" value="<?= e($search) ?>" placeholder="Search title, author, ISBN or resource ID...">
        </div>
        <div class="col-6 col-md-3">
            <select name="category" class="form-select" onchange="this.form.submit()">
                <option value="0">All categories</option>
                <?php foreach ($categories as $cat): ?>
                    <option value="<?= (int)$cat['category_id'] ?>" <?= $category_id == $cat['category_id'] ? 'selected' : '' ?>><?= e($cat['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-6 col-md-3">
            <select name="location" class="form-select" onchange="this.form.submit()">
                <option value="">All locations</option>
                <?php foreach ($locations as $loc): ?>
                    <option value="<?= e($loc) ?>" <?= $location === $loc ? 'selected' : '' ?>><?= e($loc) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    </form>

    <!-- Table -->
    <?php if (count($resources) === 0): ?>
        <p class="text-muted mb-0">No resources match your search.
            <?php if ($has_filter): ?><a href="<?= e(self_url(['tab' => $tab])) ?>">Clear filters</a><?php endif; ?></p>
    <?php else: ?>
        <div class="table-responsive">
            <table class="simple-table">
                <thead>
                    <tr><th>ID</th><th>Resource / author</th><th>Category</th><th>Location</th><th>Status</th><th>Actions</th></tr>
                </thead>
                <tbody>
                <?php foreach ($resources as $r): ?>
                    <tr>
                        <td><?= e($r['resource_code']) ?></td>
                        <td>
                            <span class="row-title"><?= e($r['title']) ?></span>
                            <span class="row-sub"><?= e($r['author']) ?></span>
                        </td>
                        <td><?= e($r['category_name']) ?></td>
                        <td><?= e($r['location']) ?></td>
                        <td><?= resource_badge($r['status']) ?></td>
                        <td class="text-nowrap">
                            <a href="<?= e(route('staff/resource_form', ['id' => (int)$r['resource_id']])) ?>">Edit</a>
                            <?php if ((int)$r['history_count'] > 0): ?>
                                <!-- Has loan history: kept for the records, so the icon is switched off -->
                                <span class="delete-icon disabled" title="Cannot delete: this resource has loan history"><i class="bi bi-trash"></i></span>
                            <?php else: ?>
                                <button type="button" class="delete-icon" title="Delete <?= e($r['resource_code']) ?>"
                                        aria-label="Delete <?= e($r['title']) ?>"
                                        data-bs-toggle="modal" data-bs-target="#deleteModal"
                                        data-id="<?= (int)$r['resource_id'] ?>"
                                        data-code="<?= e($r['resource_code']) ?>"
                                        data-title="<?= e($r['title']) ?>">
                                    <i class="bi bi-trash"></i>
                                </button>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <p class="text-muted mt-3 mb-0" style="font-size:0.75rem">
            Showing <?= count($resources) ?> of <?= $total ?> resources
            <?php if ($has_filter): ?> · <a href="<?= e(self_url(['tab' => $tab])) ?>">Clear filters</a><?php endif; ?>
        </p>

        <style>
            .delete-icon { display:inline-flex; align-items:center; justify-content:center; width:32px; height:32px;
                           margin-left:10px; border:0; border-radius:8px; background:none; color:#B42318;
                           vertical-align:middle; cursor:pointer; transition:background .15s; }
            .delete-icon:hover { background:#FEF3F2; }
            .delete-icon.disabled { color:#98A2B3; opacity:.6; cursor:not-allowed; }
            .delete-icon.disabled:hover { background:none; }
        </style>

        <!-- Delete confirmation popup (same style as the sign-out popup) -->
        <div class="modal fade" id="deleteModal" tabindex="-1" aria-labelledby="deleteModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content" style="border-radius:12px;border:1px solid var(--border)">
                    <form method="post" action="<?= e(self_url(['tab' => $tab, 'q' => $search, 'category' => $category_id, 'location' => $location])) ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="resource_id" id="deleteResourceId" value="">
                        <div class="modal-body text-center p-4">
                            <div class="mx-auto mb-3 d-flex align-items-center justify-content-center"
                                 style="width:56px;height:56px;border-radius:50%;background:#FEF3F2;color:#B42318;font-size:1.5rem">
                                <i class="bi bi-trash"></i>
                            </div>
                            <h5 class="card-title-text" id="deleteModalLabel">Delete this resource?</h5>
                            <p class="mb-1 text-muted" style="font-size:0.85rem">You are about to delete</p>
                            <p class="mb-2" style="font-weight:600" id="deleteResourceName"></p>
                            <p class="text-muted mb-4" style="font-size:0.8rem">This removes it from the catalogue and cannot be undone.</p>
                            <div class="d-flex gap-2 justify-content-center">
                                <button type="button" class="btn btn-soft" data-bs-dismiss="modal">Cancel</button>
                                <button type="submit" class="btn btn-navy" style="background:#B42318;border-color:#B42318">
                                    <i class="bi bi-trash"></i> Yes, delete
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <script>
            // Fill the popup with the resource of the icon that was clicked
            (function () {
                var modal = document.getElementById('deleteModal');
                document.body.appendChild(modal);          // keeps the popup above the whole page
                modal.addEventListener('show.bs.modal', function (event) {
                    var button = event.relatedTarget;
                    document.getElementById('deleteResourceId').value = button.getAttribute('data-id');
                    document.getElementById('deleteResourceName').textContent =
                        button.getAttribute('data-code') + ' · ' + button.getAttribute('data-title');
                });
            })();
        </script>
    <?php endif; ?>
</div>

<div class="info-box info-blue">
    <strong><i class="bi bi-info-circle"></i> Availability is always up to date</strong>
    Resource status is calculated from loans and returns. It cannot be changed manually on a resource record.
</div>
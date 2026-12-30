<?php
// =====================================================
// Suite 2: resources (model Resource) - CRUD and delete rules
// =====================================================
Tester::suite('2. Resource management (Resource model)');
$res = new Resource($pdo);

Tester::run('B01', 'create()', function () use ($pdo, $res) {
    reset_data($pdo);
    $code = $res->create(['title' => 'Test Book', 'author' => 'A. Writer', 'isbn' => '', 'category_id' => 1,
                          'location' => 'D1', 'description' => '', 'internal_notes' => '']);
    Tester::check('B01', 'Create: a new resource gets the next code after R006', 'R007', $code);
    Tester::check('B02', 'Create: an empty ISBN is saved as NULL', null,
        db_value($pdo, "SELECT isbn FROM resources WHERE resource_code = 'R007'"));
});

Tester::run('B03', 'isbnTaken()', function () use ($pdo, $res) {
    reset_data($pdo);
    Tester::check('B03', 'ISBN of resource 1 is taken when checking for resource 2', true, $res->isbnTaken('9780441013593', 2));
    Tester::check('B04', 'A resource may keep its own ISBN when it is edited', false, $res->isbnTaken('9780441013593', 1));
});

Tester::run('B05', 'update()', function () use ($pdo, $res) {
    reset_data($pdo);
    $res->update(1, ['title' => 'Dune Messiah', 'author' => 'Frank Herbert', 'isbn' => '9780441013593',
                     'category_id' => 1, 'location' => 'A1', 'description' => '', 'internal_notes' => '']);
    Tester::check('B05', 'Update: the new title is saved', 'Dune Messiah', $res->find(1)['title']);
});

Tester::run('B06', 'search()', function () use ($pdo, $res) {
    reset_data($pdo);
    $rows = $res->search('all', 'Clear', 0, '');
    Tester::check('B06', 'Read: searching the author "Clear" finds Atomic Habits', 'Atomic Habits', $rows[0]['title'] ?? null);
    add_loan($pdo, 1, 3, 10);                                   // resource 3 is now on loan
    Tester::check('B07', 'Read: the Available tab does not show a resource on loan', 5, count($res->search('available', '', 0, '')));
});

Tester::run('B08', 'hasHistory()', function () use ($pdo, $res) {
    reset_data($pdo);
    Tester::check('B08', 'A resource that was never used has no history', false, $res->hasHistory(4));
    add_loan($pdo, 1, 1, 10);
    Tester::check('B09', 'A resource with a loan has history', true, $res->hasHistory(1));
    add_loan_request($pdo, 1, 2);
    Tester::check('B10', 'A resource with only a loan request has history', true, $res->hasHistory(2));
});

Tester::run('B11', 'deleteIfUnused()', function () use ($pdo, $res) {
    reset_data($pdo);
    add_loan($pdo, 1, 1, 10, 'returned');                      // resource 1 was loaned and returned
    add_loan_request($pdo, 1, 2);                              // resource 2 has a loan request

    $outcome = function ($resource_id, $deleted) use ($pdo) {
        $still_there = (int)db_value($pdo, 'SELECT COUNT(*) FROM resources WHERE resource_id = ?', [$resource_id]) === 1;
        if (!$deleted && $still_there)  return 'refused, record kept';
        if ($deleted && !$still_there)  return 'deleted';
        return 'unexpected result';
    };

    Tester::check('B11', 'Delete is refused for a resource with loan history', 'refused, record kept', $outcome(1, $res->deleteIfUnused(1)));
    Tester::check('B12', 'Delete is refused for a resource with a loan request', 'refused, record kept', $outcome(2, $res->deleteIfUnused(2)));
    Tester::check('B13', 'Delete works for an unused resource', 'deleted', $outcome(5, $res->deleteIfUnused(5)));
});

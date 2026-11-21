<?php
// The "loan_requests" table.
// A borrower ASKS to borrow an available resource. Staff then approve or reject the request.
// Approving a request creates the real loan (in the "loans" table).
class LoanRequest extends Model
{
    private $notifications;

    public function __construct($pdo)
    {
        parent::__construct($pdo);
        $this->notifications = new Notification($pdo);
    }

    // =====================================================
    // Numbers
    // =====================================================
    public function countPending()
    {
        return (int)$this->getValue("SELECT COUNT(*) FROM loan_requests WHERE status = 'pending'");
    }

    public function countPendingForBorrower($borrower_id)
    {
        return (int)$this->getValue("SELECT COUNT(*) FROM loan_requests WHERE borrower_id = ? AND status = 'pending'", [$borrower_id]);
    }

    // Numbers for the tabs: total, pending, approved, rejected (for one borrower, or for everybody)
    public function counts($borrower_id = null)
    {
        $sql = "SELECT COUNT(*) AS total,
                       COALESCE(SUM(status = 'pending'), 0)  AS pending,
                       COALESCE(SUM(status = 'approved'), 0) AS approved,
                       COALESCE(SUM(status = 'rejected'), 0) AS rejected
                FROM loan_requests";
        $params = [];
        if ($borrower_id !== null) {
            $sql .= ' WHERE borrower_id = ?';
            $params[] = $borrower_id;
        }
        return $this->getRow($sql, $params);
    }

    // The waiting request of this borrower for this resource (false if there is none)
    public function pendingFor($borrower_id, $resource_id)
    {
        return $this->getRow(
            "SELECT * FROM loan_requests WHERE borrower_id = ? AND resource_id = ? AND status = 'pending'",
            [$borrower_id, $resource_id]
        );
    }

    // =====================================================
    // Borrower side (only mine: WHERE borrower_id = ...)
    // $tab: all, pending, approved or rejected
    // =====================================================
    public function listForBorrower($borrower_id, $tab)
    {
        $sql = "SELECT lr.*, r.title, r.resource_code
                FROM loan_requests lr
                JOIN resources r ON r.resource_id = lr.resource_id
                WHERE lr.borrower_id = ?";
        $params = [$borrower_id];
        if ($tab !== 'all') {
            $sql     .= ' AND lr.status = ?';
            $params[] = $tab;
        }
        $sql .= ' ORDER BY lr.submitted_at DESC, lr.request_id DESC';

        return $this->getRows($sql, $params);
    }

    public function findForBorrower($request_id, $borrower_id)
    {
        return $this->getRow(
            "SELECT lr.*, r.title, r.author, r.resource_code, r.location,
                    l.loan_date, l.due_date AS loan_due
             FROM loan_requests lr
             JOIN resources r ON r.resource_id = lr.resource_id
             LEFT JOIN loans l ON l.loan_id = lr.loan_id
             WHERE lr.request_id = ? AND lr.borrower_id = ?",
            [$request_id, $borrower_id]
        );
    }

    // =====================================================
    // Staff side. $tab: all, pending, approved or rejected. $dates: all, 7 or 30
    // =====================================================
    public function listForStaff($tab, $search, $dates)
    {
        $where  = [];
        $params = [];

        if ($tab !== 'all') {
            $where[]  = 'lr.status = ?';
            $params[] = $tab;
        }
        if ($search !== '') {
            $like  = '%' . $search . '%';
            $parts = ['r.title LIKE ?', "CONCAT(b.first_name, ' ', b.last_name) LIKE ?", 'r.resource_code LIKE ?'];
            array_push($params, $like, $like, $like);
            $digits = preg_replace('/\D/', '', $search);          // "LR12" or "12" finds request 12
            if ($digits !== '') {
                $parts[]  = 'lr.request_id = ?';
                $params[] = (int)$digits;
            }
            $where[] = '(' . implode(' OR ', $parts) . ')';
        }
        if ($dates !== 'all') {
            $where[]  = 'lr.submitted_at >= DATE_SUB(NOW(), INTERVAL ? DAY)';
            $params[] = (int)$dates;
        }

        $sql = "SELECT lr.*, r.title, r.resource_code, CONCAT(b.first_name, ' ', b.last_name) AS borrower_name
                FROM loan_requests lr
                JOIN resources r ON r.resource_id = lr.resource_id
                JOIN borrowers b ON b.borrower_id = lr.borrower_id";
        if (count($where) > 0) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        $sql .= " ORDER BY (lr.status = 'pending') DESC, lr.submitted_at DESC";

        return $this->getRows($sql, $params);
    }

    public function findForStaff($request_id)
    {
        return $this->getRow(
            "SELECT lr.*, r.title, r.author, r.resource_code, r.location, r.status AS resource_status,
                    b.borrower_code, b.email AS borrower_email, b.membership_status,
                    CONCAT(b.first_name, ' ', b.last_name) AS borrower_name,
                    l.loan_date, l.due_date AS loan_due,
                    u.full_name AS decided_by_name
             FROM loan_requests lr
             JOIN resources r ON r.resource_id = lr.resource_id
             JOIN borrowers b ON b.borrower_id = lr.borrower_id
             LEFT JOIN loans l ON l.loan_id = lr.loan_id
             LEFT JOIN users u ON u.user_id = lr.decided_by
             WHERE lr.request_id = ?",
            [$request_id]
        );
    }

    // =====================================================
    // A borrower sends a loan request
    // $max_active = the most loans a borrower may have at the same time (3).
    // Active loans + waiting requests together may not go over that number.
    // Returns ['id' => new request number, 'errors' => [...]]. No errors means it worked.
    // =====================================================
    public function submit($borrower_id, $user_id, $resource_id, $max_active)
    {
        $errors = [];
        $new_id = 0;

        try {
            $this->pdo->beginTransaction();

            // Lock this borrower's row so two requests sent at the same moment cannot skip the limit
            $borrower = $this->getRow('SELECT * FROM borrowers WHERE borrower_id = ? FOR UPDATE', [$borrower_id]);
            $resource = $this->getRow('SELECT * FROM resources WHERE resource_id = ?', [$resource_id]);

            if (!$borrower || $borrower['membership_status'] !== 'active') {
                $errors[] = 'Your membership is not active. Please contact library staff.';
            } elseif (!$resource) {
                $errors[] = 'That resource could not be found.';
            } elseif ($resource['status'] !== 'available') {
                $errors[] = 'This resource is not available right now.';
            } else {
                $active  = (int)$this->getValue("SELECT COUNT(*) FROM loans WHERE borrower_id = ? AND status = 'active'", [$borrower_id]);
                $pending = (int)$this->getValue("SELECT COUNT(*) FROM loan_requests WHERE borrower_id = ? AND status = 'pending'", [$borrower_id]);

                if ($this->pendingFor($borrower_id, $resource_id)) {
                    $errors[] = 'You already sent a loan request for this resource.';
                } elseif ($active + $pending >= $max_active) {
                    $errors[] = 'You can have at most ' . $max_active . ' active loans and loan requests at the same time. You have ' . $active . ' active loan(s) and ' . $pending . ' waiting request(s).';
                }
            }

            if (count($errors) === 0) {
                $this->run('INSERT INTO loan_requests (borrower_id, resource_id) VALUES (?, ?)', [$borrower_id, $resource_id]);
                $new_id = (int)$this->pdo->lastInsertId();
                $lr     = 'LR' . $new_id;

                // Tell the borrower
                $this->notifications->add(
                    $user_id, 'request_received',
                    $lr . ' is awaiting review',
                    'You asked to borrow ' . $resource['title'] . '. Staff will approve or reject your request.'
                );

                // Tell every active staff member
                $users = new User($this->pdo);
                foreach ($users->activeStaffIds() as $staff_id) {
                    $this->notifications->add(
                        $staff_id, 'request_received',
                        'New loan request ' . $lr,
                        $borrower['first_name'] . ' ' . $borrower['last_name'] . ' asked to borrow ' . $resource['title'] . '.'
                    );
                }

                $this->pdo->commit();
            } else {
                $this->pdo->rollBack();
            }
        } catch (PDOException $ex) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            $new_id   = 0;
            $errors[] = 'The request could not be saved. Please try again.';
        }

        return ['id' => $new_id, 'errors' => $errors];
    }

    // =====================================================
    // Staff approve or reject a request. $decision is 'approve' or 'reject'.
    // Approving CREATES THE LOAN (today, due after $loan_period days).
    // Returns ['errors' => [...], 'message' => '...']. No errors means it worked.
    // =====================================================
    public function decide($request_id, $decision, $note_text, $staff_user_id, $max_active, $loan_period)
    {
        $errors  = [];
        $message = '';

        try {
            $this->pdo->beginTransaction();

            // Lock the request, the borrower and the resource so nobody changes them at the same time
            $req = $this->getRow('SELECT * FROM loan_requests WHERE request_id = ? FOR UPDATE', [$request_id]);

            if (!$req || $req['status'] !== 'pending') {
                $errors[] = 'This request has already been decided.';
            } else {
                $borrower = $this->getRow('SELECT * FROM borrowers WHERE borrower_id = ? FOR UPDATE', [$req['borrower_id']]);
                $resource = $this->getRow('SELECT * FROM resources WHERE resource_id = ? FOR UPDATE', [$req['resource_id']]);

                if ($decision === 'approve') {
                    $active = (int)$this->getValue("SELECT COUNT(*) FROM loans WHERE borrower_id = ? AND status = 'active'", [$req['borrower_id']]);

                    if ($resource['status'] !== 'available') {
                        $errors[] = 'This resource is no longer available.';
                    } elseif ($borrower['membership_status'] !== 'active') {
                        $errors[] = 'This borrower is not an active member.';
                    } elseif ($active >= $max_active) {
                        $errors[] = 'This borrower already has ' . $active . ' active loans. The limit is ' . $max_active . '.';
                    }
                }
            }

            if (count($errors) === 0) {
                $note = ($note_text === '') ? null : $note_text;
                $lr   = 'LR' . $request_id;

                if ($decision === 'approve') {
                    $today = $this->getValue('SELECT CURDATE()');
                    $due   = date('Y-m-d', strtotime($today . ' +' . $loan_period . ' days'));

                    // Step 1: create the loan
                    $this->run(
                        "INSERT INTO loans (borrower_id, resource_id, loan_date, original_due_date, due_date, status, registered_by)
                         VALUES (?, ?, ?, ?, ?, 'active', ?)",
                        [$req['borrower_id'], $req['resource_id'], $today, $due, $due, $staff_user_id]
                    );
                    $loan_id = (int)$this->pdo->lastInsertId();

                    // Step 2: the resource is now on loan
                    $this->run("UPDATE resources SET status = 'on_loan' WHERE resource_id = ?", [$req['resource_id']]);

                    // Step 3: mark the request approved and remember which loan it created
                    $this->run(
                        "UPDATE loan_requests SET status = 'approved', decided_by = ?, decided_at = NOW(), decision_note = ?, loan_id = ? WHERE request_id = ?",
                        [$staff_user_id, $note, $loan_id, $request_id]
                    );

                    // Step 4: tell the borrower
                    $this->notifications->add(
                        $borrower['user_id'], 'renewal_approved',
                        'Loan approved: ' . $resource['title'],
                        $lr . ' was approved. Please collect it at the library desk. Due back on ' . format_date($due) . '. Loan LN' . str_pad($loan_id, 4, '0', STR_PAD_LEFT) . '.',
                        $loan_id
                    );

                    // Step 5: other borrowers waiting for the same resource cannot get it now
                    $others = $this->getRows(
                        "SELECT lr.request_id, b.user_id
                         FROM loan_requests lr
                         JOIN borrowers b ON b.borrower_id = lr.borrower_id
                         WHERE lr.resource_id = ? AND lr.status = 'pending' AND lr.request_id <> ?",
                        [$req['resource_id'], $request_id]
                    );
                    foreach ($others as $other) {
                        $this->run(
                            "UPDATE loan_requests SET status = 'rejected', decided_by = ?, decided_at = NOW(),
                                    decision_note = 'This resource was loaned to another borrower.'
                             WHERE request_id = ?",
                            [$staff_user_id, $other['request_id']]
                        );
                        $this->notifications->add(
                            $other['user_id'], 'renewal_rejected',
                            'Loan request rejected: ' . $resource['title'],
                            'LR' . $other['request_id'] . ' was rejected. This resource was loaned to another borrower.'
                        );
                    }

                    $message = $lr . ' approved. Loan LN' . str_pad($loan_id, 4, '0', STR_PAD_LEFT) . ' was created and is due on ' . format_date($due) . '.';
                } else {
                    $this->run(
                        "UPDATE loan_requests SET status = 'rejected', decided_by = ?, decided_at = NOW(), decision_note = ? WHERE request_id = ?",
                        [$staff_user_id, $note, $request_id]
                    );
                    $this->notifications->add(
                        $borrower['user_id'], 'renewal_rejected',
                        'Loan request rejected: ' . $resource['title'],
                        $lr . ' was rejected. Reason: ' . $note_text
                    );
                    $message = $lr . ' rejected.';
                }

                $this->pdo->commit();
            } else {
                $this->pdo->rollBack();
            }
        } catch (PDOException $ex) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            $message  = '';
            $errors[] = 'The decision could not be saved. Please try again.';
        }

        return ['errors' => $errors, 'message' => $message];
    }
}
<?php
// Staff: loans and returns (list + process a return) and loan requests (approve or reject)
class StaffLoanController extends Controller
{
    // =====================================================
    // Loans & Returns
    // =====================================================
    public function index()
    {
        $this->requireRole('staff');

        $loans = new Loan($this->pdo);

        $today = $loans->today();

        // ---------- What did the user ask for? ----------
        $tab = $_GET['tab'] ?? 'active';
        if (!in_array($tab, ['all', 'active', 'returned', 'overdue'])) {
            $tab = 'active';
        }
        $search = trim($_GET['q'] ?? '');
        $sort   = ($_GET['sort'] ?? 'due_asc') === 'due_desc' ? 'due_desc' : 'due_asc';

        $selected_id       = (int)($_GET['loan'] ?? 0);
        $return_errors     = [];
        $return_date_value = $today;      // what the date box shows

        // =====================================================
        // PROCESS A RETURN (the form on the right was submitted)
        // =====================================================
        if ($this->isPost() && ($_POST['action'] ?? '') === 'return') {

            $selected_id       = (int)($_POST['loan_id'] ?? 0);
            $return_date       = trim($_POST['return_date'] ?? '');
            $return_date_value = $_POST['return_date'] ?? $today;
            $done_message      = '';

            if (!csrf_ok()) {
                $return_errors[] = 'Your session expired. Please try again.';
            }
            if (!valid_date($return_date)) {
                $return_errors[] = 'Please enter a valid return date.';
            } elseif ($return_date > $today) {
                $return_errors[] = 'The return date cannot be in the future.';
            }

            if (count($return_errors) === 0) {
                // The model saves all the steps together
                $result          = $loans->processReturn($selected_id, $return_date, $_SESSION['user_id']);
                $return_errors   = $result['errors'];
                $done_message    = $result['message'];
            }

            if (count($return_errors) === 0 && $done_message !== '') {
                set_flash('success', $done_message);
                redirect('staff/loans', ['tab' => $tab]);
            }
        }

        // ---------- The loan shown in the right-hand panel ----------
        $selected = null;
        if ($selected_id > 0) {
            $selected = $loans->find($selected_id);
        }

        $this->render('staff/loans', [
            'page_title'        => 'Loans & Returns',
            'active_page'       => 'loans',
            'today'             => $today,
            'tab'               => $tab,
            'search'            => $search,
            'sort'              => $sort,
            'selected_id'       => $selected_id,
            'return_errors'     => $return_errors,
            'return_date_value' => $return_date_value,
            'loans'             => $loans->listForStaff($tab, $search, $sort),
            'counts'            => $loans->counts(),
            'selected'          => $selected,
        ]);
    }

    // =====================================================
    // Loan requests (a borrower asks, staff approve or reject)
    // =====================================================
    public function requests()
    {
        $this->requireRole('staff');

        $requests = new LoanRequest($this->pdo);
        $loans    = new Loan($this->pdo);
        $settings = new Setting($this->pdo);

        $max_active  = (int)$settings->get('max_active_loans', 3);    // most loans one borrower may have
        $loan_period = (int)$settings->get('loan_period_days', 14);

        // ---------- What did the user ask for? ----------
        $tab = $_GET['tab'] ?? 'pending';
        if (!in_array($tab, ['all', 'pending', 'approved', 'rejected'])) {
            $tab = 'pending';
        }
        $search = trim($_GET['q'] ?? '');
        $dates  = $_GET['dates'] ?? 'all';
        if (!in_array($dates, ['all', '7', '30'])) {
            $dates = 'all';
        }
        $selected_id     = (int)($_GET['id'] ?? 0);
        $decision_errors = [];
        $posted_note     = '';

        // =====================================================
        // APPROVE OR REJECT (the form on the right was submitted)
        // =====================================================
        if ($this->isPost()) {

            $selected_id  = (int)($_POST['request_id'] ?? 0);
            $decision     = $_POST['decision'] ?? '';
            $posted_note  = trim($_POST['decision_note'] ?? '');
            $done_message = '';

            if (!csrf_ok())                                  $decision_errors[] = 'Your session expired. Please try again.';
            if (!in_array($decision, ['approve', 'reject'])) $decision_errors[] = 'Please choose Approve or Reject.';
            if ($decision === 'reject' && $posted_note === '') {
                $decision_errors[] = 'Please add a decision note explaining why the request is rejected.';
            }
            if (strlen($posted_note) > 500) {
                $decision_errors[] = 'The decision note must be 500 characters or fewer.';
            }

            if (count($decision_errors) === 0) {
                // The model checks the rules and saves everything together
                $result          = $requests->decide($selected_id, $decision, $posted_note, $_SESSION['user_id'], $max_active, $loan_period);
                $decision_errors = $result['errors'];
                $done_message    = $result['message'];
            }

            if (count($decision_errors) === 0 && $done_message !== '') {
                set_flash('success', $done_message);
                redirect('staff/loan_requests', ['tab' => $tab]);
            }
        }

        // ---------- The request shown in the right-hand panel ----------
        $selected        = null;
        $borrower_active = 0;
        $problem         = '';      // '' means the request can be approved

        if ($selected_id > 0) {
            $selected = $requests->findForStaff($selected_id);
        }
        if ($selected) {
            $borrower_active = $loans->countActiveForBorrower($selected['borrower_id']);

            if ($selected['status'] === 'pending') {
                if ($selected['resource_status'] !== 'available') {
                    $problem = 'This resource is no longer available.';
                } elseif ($selected['membership_status'] !== 'active') {
                    $problem = 'This borrower is not an active member.';
                } elseif ($borrower_active >= $max_active) {
                    $problem = 'This borrower already has ' . $borrower_active . ' active loans (the limit is ' . $max_active . ').';
                }
            }
        }

        $this->render('staff/loan_requests', [
            'page_title'      => 'Loan Requests',
            'active_page'     => 'requests',
            'max_active'      => $max_active,
            'loan_period'     => $loan_period,
            'tab'             => $tab,
            'search'          => $search,
            'dates'           => $dates,
            'selected_id'     => $selected_id,
            'decision_errors' => $decision_errors,
            'posted_note'     => $posted_note,
            'requests'        => $requests->listForStaff($tab, $search, $dates),
            'counts'          => $requests->counts(),
            'selected'        => $selected,
            'borrower_active' => $borrower_active,
            'problem'         => $problem,
        ]);
    }
}
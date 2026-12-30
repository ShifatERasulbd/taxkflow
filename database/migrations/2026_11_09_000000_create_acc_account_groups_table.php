<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Turns the chart of accounts into a tree:
 *   type (Asset, Equity, Liabilities, Revenue, Expenses)
 *     → Group (level 1) → Sub group (level 2) → Sub-sub group (level 3)
 *       → GL accounts (level 4: the acc_accounts rows journals post to)
 *
 * Seeds the company's chart and slots the accounts that already exist into it. Existing accounts keep
 * their id, postings and posting rules; they get a code in their group's range, and an account that
 * the company chart names differently is renamed while it still has its original seeded name.
 * Rolling back drops the groups but leaves those codes and names as they are.
 */
return new class extends Migration
{
    /**
     * type => [Group => [Sub group => [Sub-sub group => GL accounts]]], in display order.
     *
     * A GL account is [code, name, subtype], optionally with 'from' and 'was': the code and name the
     * starting chart gave the existing account that moves here. It is renamed only while it still has
     * that name. A null name keeps the existing account as it is and adds nothing when it doesn't
     * exist. 'banks' collects every bank account (subtype "bank"), which is how Bank Accounts adds them.
     */
    private const TREE = [
        'asset' => [
            'Non-Current Asset' => [
                'Fixed Assets' => [
                    'Furniture & Fixture' => [
                        ['1000', 'Furniture & Fixture', 'fixed_asset'],
                        ['1001', 'Office Renovation', 'fixed_asset'],
                    ],
                    'Office Equipment' => [
                        ['1010', 'Computer & Accessories', 'fixed_asset'],
                        ['1011', 'Office Equipment', 'fixed_asset'],
                    ],
                ],
                'Intangible Asset' => [
                    'Software' => [
                        ['1100', 'ERP Software-Finance', 'intangible_asset'],
                    ],
                ],
                'Accumulated Depreciation' => [
                    'Accumulated Depreciation-Furniture & Fixture' => [
                        ['1200', 'Accumulated Depreciation-Furniture & Fixture', 'accumulated_depreciation'],
                        ['1201', 'Accumulated Depreciation-Office Renovation', 'accumulated_depreciation'],
                    ],
                    'Accumulated Depreciation-Office Equipment' => [
                        ['1210', 'Accumulated Depreciation-Computer & Accessories', 'accumulated_depreciation'],
                    ],
                ],
            ],
            'Current Asset' => [
                'Cash and Cash Equivalents' => [
                    'Cash' => [
                        ['1400', 'Cash in Hand', 'cash', 'from' => '1000', 'was' => 'Cash & Bank'],
                    ],
                    'Bank' => 'banks', // 1410, 1420 ... as Bank Accounts numbers them
                ],
                'Accounts Receivables' => [
                    'Accounts Receivables' => [
                        ['1500', 'Accounts Receivables', 'receivable'],
                        ['1510', null, null, 'from' => '1100', 'was' => 'Stripe Clearing'],
                        ['1520', null, null, 'from' => '1200', 'was' => 'Amazon Clearing'],
                    ],
                ],
                'Inter Company Current Account' => [
                    'Inter Company Receivables' => [
                        ['1600', 'Inter Company Receivables-Company X', 'receivable'],
                    ],
                ],
                'Advance Deposits and Prepayments' => [
                    'Advance to Suppliers' => [
                        ['1700', 'Advance to Suppliers-Control GL', 'advance'],
                    ],
                    'Advance to Staff' => [
                        ['1710', 'Advance to Staff-Official Expense', 'advance'],
                        ['1711', 'Advance to Staff-Salary', 'advance'],
                    ],
                    'Other Advance' => [
                        ['1720', 'Other Advance', 'advance'],
                        ['1721', 'AIT Deducted At Source', 'advance'],
                    ],
                ],
                'Inventory' => [
                    'Inventory' => [
                        ['1800', 'Finished Goods', 'inventory', 'from' => '1300', 'was' => 'Inventory'],
                    ],
                ],
            ],
        ],
        'equity' => [
            'Equity' => [
                'Capital and Reserve' => [
                    'Capital and Reserve' => [
                        ['3000', 'Paid-up Capital-Micheal', 'capital'],
                        ['3001', 'Paid-up Capital-Rai', 'capital'],
                        ['3002', 'Retained Earnings', 'retained_earnings'],
                        ['3010', null, null, 'from' => '3000', 'was' => "Owner's Equity"],
                        ['3011', null, null, 'from' => '3100', 'was' => "Owner's Drawings"],
                    ],
                ],
            ],
        ],
        'liability' => [
            'Non-Current Liability' => [
                'Long Term Loan' => [
                    'Bank Loan' => [
                        ['2000', 'Bank 1', 'loan'],
                    ],
                ],
            ],
            'Current Liability' => [
                'Accounts Payables' => [
                    'Accounts Payables' => [
                        ['2100', 'Accounts Payables', 'payable', 'from' => '2100', 'was' => 'Accounts Payable'],
                        ['2101', 'Corporate Tax Payables', 'tax'],
                        ['2102', null, null, 'from' => '2000', 'was' => 'Sales Tax Payable'],
                    ],
                ],
                'Inter Company Current Account' => [
                    'Inter Company Payables' => [
                        ['2200', 'Inter Company Payables-Company X', 'payable'],
                    ],
                ],
                'Provision and Accruals' => [
                    'Accruals' => [
                        ['2300', 'Accruals-Salary and Benefits', 'accrual'],
                        ['2301', 'Accruals-Consultancy Fees', 'accrual'],
                    ],
                    'Provision' => [
                        ['2310', 'Provision for Audit Fees', 'provision'],
                    ],
                ],
                'Short Term Loan' => [
                    'Credit Card' => [
                        ['2400', 'Bank X', 'credit_card'],
                    ],
                    'Short Term Loan' => [
                        ['2410', 'Bank Y', 'loan'],
                    ],
                ],
            ],
        ],
        'revenue' => [
            'Revenue' => [
                'Revenue' => [
                    'Sales Revenue' => [
                        ['4000', 'Sales', 'sales', 'from' => '4000', 'was' => 'Sales Revenue'],
                        ['4001', 'Commission Income', 'sales'],
                        ['4002', null, null, 'from' => '4100', 'was' => 'Shipping Income'],
                    ],
                    'Other Income' => [
                        ['4100', 'Interest Income', 'other_income'],
                        ['4101', null, null, 'from' => '4900', 'was' => 'Other Income'],
                    ],
                ],
            ],
        ],
        'expense' => [
            'Expenses' => [
                'Cost of Goods Sold' => [
                    'Cost of Goods Sold-Finished Goods' => [
                        ['5000', 'Cost of Goods Sold', 'cogs', 'from' => '5000', 'was' => 'Cost of Goods Sold'],
                    ],
                    'Cost of Goods Sold-Others' => [
                        ['5010', 'Freight Forwarding', 'cogs'],
                    ],
                ],
                'Manpower' => [
                    'Salary and Benefits' => [
                        ['5100', 'Salary', 'operating', 'from' => '6100', 'was' => 'Salaries & Wages'],
                        ['5101', 'Directors Salary', 'operating'],
                        ['5102', 'Management Allowance & Bonus', 'operating'],
                        ['5103', 'Medical Expenses', 'operating'],
                    ],
                ],
                'Operation' => [
                    'General and Administration' => [
                        ['5200', 'Printing & Stationery', 'operating'],
                        ['5201', 'Stationery', 'operating'],
                        ['5202', 'Internet Charge', 'operating'],
                        ['5203', 'Courier & Postage', 'operating', 'from' => '5100', 'was' => 'Shipping & Postage'],
                        ['5204', 'Vehicle Repair & Maintenance', 'operating'],
                        ['5205', 'Vehicle Rent', 'operating'],
                        ['5206', 'Vehicle Fuel', 'operating'],
                        ['5207', 'Office Conveyance', 'operating'],
                        ['5208', 'Legal Fees', 'operating'],
                        ['5209', 'Traveling Insurance', 'operating'],
                        ['5210', 'Insurance Premium-Fixed Assets', 'operating'],
                        ['5211', 'Consultancy Fees', 'operating'],
                        ['5212', 'Gift & Donation', 'operating'],
                        ['5213', 'Subscription Fees', 'operating', 'from' => '6400', 'was' => 'Software & Subscriptions'],
                        ['5214', 'Domain & Hosting Cost', 'operating'],
                        ['5215', 'Audit Fees', 'operating'],
                        ['5216', 'Designer Fees', 'operating'],
                        ['5217', 'Entertainment', 'operating'],
                        ['5218', 'Misc. Expenses', 'other_expense', 'from' => '6900', 'was' => 'Miscellaneous Expense'],
                        ['5219', 'Bad Debt Expenses', 'operating'],
                        ['5230', null, null, 'from' => '6000', 'was' => 'Rent'],
                        ['5231', null, null, 'from' => '6200', 'was' => 'Utilities'],
                        ['5232', null, null, 'from' => '6500', 'was' => 'Office Supplies'],
                    ],
                ],
                'Licenses and Renewal Fee' => [
                    'Licenses and Renewal Fee' => [
                        ['5300', 'Licenses and Renewal Fee-Govt. Fees', 'operating'],
                    ],
                ],
                'Tax & VAT' => [
                    'Tax & VAT' => [
                        ['5400', 'Income Tax Expenses', 'other_expense'],
                    ],
                ],
                'Sales & Marketing' => [
                    'Marketing Promotion' => [
                        ['5500', 'General Advertisement', 'operating', 'from' => '6300', 'was' => 'Advertising & Marketing'],
                        ['5501', null, null, 'from' => '5300', 'was' => 'Marketplace Fees'],
                    ],
                ],
                'Finance Cost' => [
                    'Bank Charges' => [
                        ['5600', 'Bank Charges', 'operating', 'from' => '6600', 'was' => 'Bank Charges'],
                        ['5601', 'TT Charge', 'operating'],
                        ['5602', null, null, 'from' => '5200', 'was' => 'Payment Processing Fees'],
                    ],
                ],
                'Depreciation & Amortization' => [],
            ],
        ],
    ];

    /** Bank accounts are numbered 1410, 1420 ... 1490 (BankAccountController::nextCode follows them) */
    private const FIRST_BANK_CODE = 1410;

    /** Codes in use; free() hands out the first one at or after the code asked for */
    private array $taken = [];

    /** The existing account each GL row of TREE takes, by the row's position in the tree */
    private array $matched = [];

    private int $row = 0;

    private $now;

    public function up(): void
    {
        if (! Schema::hasTable('acc_account_groups')) {
            Schema::create('acc_account_groups', function (Blueprint $table) {
                $table->id();
                $table->foreignId('parent_id')->nullable()->constrained('acc_account_groups')->restrictOnDelete();
                $table->string('type', 20)->index();
                $table->string('name', 100);
                $table->unsignedInteger('sort')->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasColumn('acc_accounts', 'group_id')) {
            Schema::table('acc_accounts', function (Blueprint $table) {
                $table->foreignId('group_id')->nullable()->after('type')->constrained('acc_account_groups')->nullOnDelete();
            });
        }

        // Seed only a chart that isn't grouped yet
        if (DB::table('acc_account_groups')->exists()) {
            return;
        }

        DB::transaction(fn () => $this->seed());
    }

    private function seed(): void
    {
        $this->now = now();
        $accounts = DB::table('acc_accounts')->orderBy('code')->get(['id', 'code', 'name', 'type', 'subtype']);
        $isBank = fn ($a) => $a->type === 'asset' && $a->subtype === 'bank';
        $banks = $accounts->filter($isBank)->values();
        $this->match($accounts->reject($isBank)->keyBy('id'));

        // Park every account this moves on a temporary code, so the codes they move to are free
        foreach ([...$banks->pluck('id'), ...array_map(fn ($a) => $a->id, $this->matched)] as $id) {
            DB::table('acc_accounts')->where('id', $id)->update(['code' => "~$id"]);
        }
        $this->taken = DB::table('acc_accounts')->pluck('code')->flip()->all();

        foreach (self::TREE as $type => $groups) {
            $this->groups($type, null, $groups, $banks);
        }
    }

    /** Every GL row of TREE as [type, row], in tree order */
    private function rows(array $groups, string $type): array
    {
        $rows = [];
        foreach ($groups as $children) {
            if ($children === 'banks') {
                continue;
            }
            $rows = [...$rows, ...($children && array_is_list($children)
                ? array_map(fn ($row) => [$type, $row], $children)
                : $this->rows($children, $type))];
        }

        return $rows;
    }

    /**
     * Pair GL rows with accounts that already exist, each account taken once:
     *   1. the starting chart's account, still at its code ('from') and name ('was');
     *   2. an account with the row's name, or the starting name ('was') - an account added by hand or
     *      a chart grouped before (so rolling back and migrating again doesn't duplicate anything);
     *   3. whatever account is still at the starting code, even if renamed.
     */
    private function match($pool): void
    {
        $rows = [];
        foreach (self::TREE as $type => $groups) {
            $rows = [...$rows, ...$this->rows($groups, $type)];
        }

        $same = fn (string $a, ?string $b) => $b !== null && mb_strtolower(trim($a)) === mb_strtolower(trim($b));
        $steps = [
            fn ($a, $type, $row) => isset($row['from']) && $a->code === $row['from'] && $a->name === $row['was'],
            fn ($a, $type, $row) => $same($a->name, $row[1]) || $same($a->name, $row['was'] ?? null),
            fn ($a, $type, $row) => isset($row['from']) && $a->code === $row['from'],
        ];

        foreach ($steps as $test) {
            foreach ($rows as $i => [$type, $row]) {
                if (isset($this->matched[$i])) {
                    continue;
                }
                $found = $pool->first(fn ($a) => $a->type === $type && $test($a, $type, $row));
                if ($found) {
                    $this->matched[$i] = $found;
                    $pool->forget($found->id);
                }
            }
        }
    }

    private function groups(string $type, ?int $parentId, array $groups, $banks): void
    {
        $sort = 0;
        foreach ($groups as $name => $children) {
            $id = DB::table('acc_account_groups')->insertGetId([
                'parent_id' => $parentId, 'type' => $type, 'name' => $name, 'sort' => ++$sort,
                'created_at' => $this->now, 'updated_at' => $this->now,
            ]);

            if ($children === 'banks') {
                foreach ($banks as $i => $bank) {
                    DB::table('acc_accounts')->where('id', $bank->id)->update([
                        'code' => $this->free(self::FIRST_BANK_CODE + 10 * min($i, 8)), 'group_id' => $id, 'updated_at' => $this->now,
                    ]);
                }
            } elseif ($children && array_is_list($children)) {
                $this->accounts($type, $id, $children);
            } else {
                $this->groups($type, $id, $children, $banks);
            }
        }
    }

    private function accounts(string $type, int $groupId, array $rows): void
    {
        foreach ($rows as $row) {
            [$code, $name, $subtype] = $row;
            $old = $this->matched[$this->row++] ?? null;

            if ($old) {
                $update = ['code' => $this->free($code), 'group_id' => $groupId, 'updated_at' => $this->now];
                if ($name !== null && $old->name === ($row['was'] ?? null)) {
                    $update['name'] = $name;
                }
                DB::table('acc_accounts')->where('id', $old->id)->update($update);
            } elseif ($name !== null) {
                DB::table('acc_accounts')->insert([
                    'code' => $this->free($code), 'name' => $name, 'type' => $type, 'subtype' => $subtype,
                    'group_id' => $groupId, 'is_active' => true, 'created_at' => $this->now, 'updated_at' => $this->now,
                ]);
            }
        }
    }

    private function free(int|string $code): string
    {
        $n = (int) $code;
        while (isset($this->taken[(string) $n])) {
            $n++;
        }
        $this->taken[(string) $n] = true;

        return (string) $n;
    }

    public function down(): void
    {
        if (Schema::hasColumn('acc_accounts', 'group_id')) {
            Schema::table('acc_accounts', fn (Blueprint $table) => $table->dropConstrainedForeignId('group_id'));
        }
        Schema::dropIfExists('acc_account_groups');
    }
};

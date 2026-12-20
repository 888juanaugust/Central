# Payroll on, for Keuangan

## Context
The Drive's "Fitur Keuangan - Java Indo" lists Karyawan, Gaji and the PPh 21 forms (SPT PPh 21 and
bukti potong) among Keuangan's menus. The swimlanes "Karyawan", "Gaji" and "Laporan" put Keuangan
in the lane that fills the employee form, runs the monthly pay and reads the forms. The test round
of 5 Dec, run as Keuangan, found no Karyawan menu.

The base already has all of it: the Employee screen (personal data, employment, address, income
tax, pay, salary account), Salary Components (Gaji/Tunjangan), Payroll Entries with "Calculate
payroll" (TER per PMK 168/2023, BPJS, the December annual recalculation), the Art. 21 return and the
A1 slips, and the payment of a payroll entry from Kas & Bank. Central started with the module off
(`config/client.php`), and Karyawan was the Owner's alone.

## Decision (owner, 20 Dec)
Turn payroll on. Keuangan keeps the employees and runs the pay.

## Changes
- `config/client.php`: `features.payroll` becomes `true`. A new install (`erp:install`) starts with
  payroll on and seeds the salary components (`SalaryComponentSeeder`, the module's default seeder).
- `CentralGroupSeeder::matrix()`, Finance entry: ALL on Employees and Salary Components.
  - Payroll Entries (General Ledger group) and the Art. 21 return and A1 slips (Reports group) are
    already Finance's through the groups it holds whole; they show once the module is on.
  - `central:reshape-groups` applies this to an installed company, audited.
- **Base edit, named here:** the employee form's pay tab reads "Pay", which the Indonesian file
  translates as the verb "Bayar". `EmployeeResource` names the tab "Monthly pay" ("Gaji bulanan")
  and `SideTabIcons` keys its icon by that name. "Salary account" becomes "Rekening gaji" in
  `lang/id.json` (a bank account, not a ledger account). Nothing else changes in the base.
- The employee's NIK, NPWP and bank account stay `encrypted` casts (`docs/PRIVACY.md`); Keuangan's
  Export data right already covers the personal-data export on the employee.
- A Sales login stays a salesperson through `SalesPeople`. When Keuangan edits that employee, the
  login still decides whether it is active.

## Not built
- The "Gaji" swimlane adds 20 % to the PPh 21 of an employee without an NPWP. Since 2024 a
  resident's NIK serves as the NPWP, and the base computes TER without that surcharge. This is tax
  logic: it waits for the accountant (CLAUDE.md, invariant 4).

## Tests
- `tests/Feature/Client/PayrollForFinanceTest.php`:
  - `erp:install` with no `--enable` or `--disable` turns payroll on and seeds the salary components.
  - With payroll on, a Keuangan login opens Employees, Salary Components, Payroll Entries, the
    Art. 21 return and the A1 slips. A Sales login is refused on each.
  - With payroll off, Payroll Entries and the forms are refused to Keuangan; Employees still opens.
- `RightsMatrixTest`: the Finance assertion "Karyawan stays with the Owner" becomes ALL on Employees
  and Salary Components.

## Docs
- `CLAUDE.md`: payroll among the modules that are on; the Finance row of the roles table.
- Guide: `01-tentang` (payroll on), `02-peran` (Keuangan), `17-keuangan` (UC 17.8, payroll, with two
  screenshots taken by `tools/guide/capture.mjs`: `karyawan-gaji`, `pencatatan-gaji` for November so
  the TER withholding shows), `40-lampiran-hak` (Karyawan and Gaji/Tunjangan no longer the
  Administrator's alone), `42-lampiran-layar` (the payroll screens no longer marked off). Then
  `npm run guide`.
- `php artisan erp:standard` when it changes anything.

## Live steps for the owner
1. `git pull`, then `deploy/deploy.sh` (no migration).
2. The Owner turns Payroll on: Preferences → Features → "Payroll entries and salary components"
   (audited). A new install needs nothing: the config turns it on.
3. `php artisan db:seed --class="Database\Seeders\Defaults\SalaryComponentSeeder" --force` (four
   components on account 6100; idempotent).
4. `php artisan central:reshape-groups` (Keuangan's new rights, audited).
5. Check Preferences → Accounts: salaries 6100, salaries payable 2230, PPh 21 withheld 2220, BPJS
   owed 2240, BPJS expense 6110.

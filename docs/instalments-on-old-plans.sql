-- The unpaid instalments on old plans (Is Active = No) that the collection job takes
-- when "Take payments on plans that are not the latest in their series" is on.
-- Run it before the setting is switched on, or after plans are imported. See README.md.
--
-- READ ONLY: one SELECT, no temporary tables, nothing is written. It needs MySQL 8.
-- The conditions are the collection job's own (buildPendingInvoicesQuery() in PaymentCollectionEvent.php),
-- with "Is Active is not Yes" in place of "Is Active = Yes". Two differences:
--   * instalments due later are listed too (taken = 'when due'), because they are taken as they fall due;
--   * plans whose mandate ID is blank are left out, because nothing can be taken on them.
-- A mandate that is Inactive in CiviCRM is still listed. The job does not look at that status, and GoCardless takes
-- the payment if the mandate is active there. Imported plans are Inactive when no mandate status was given.
-- If the job's conditions change, change them here too. PaymentCollectionEventTest compares the two.
--
-- If an instalment should not be collected, see "if_not_collecting". A renewed plan has the same mandate as the
-- plan it replaced, and the normal Cancel form on the old plan also cancels that mandate at GoCardless, which
-- stops the new plan as well.
--
-- One row per instalment. Record IDs only, no names.
WITH
status AS (
  SELECT g.name AS grp, v.name, CAST(v.value AS UNSIGNED) AS id
  FROM civicrm_option_value v
  INNER JOIN civicrm_option_group g ON g.id = v.option_group_id
  WHERE g.name IN ('contribution_status', 'contribution_recur_status')
),
-- which membership(s) each plan belongs to: through its instalments, or as the plan shown on the membership
plan_membership AS (
  SELECT c.contribution_recur_id AS plan_id, mp.membership_id
  FROM civicrm_membership_payment mp
  INNER JOIN civicrm_contribution c ON c.id = mp.contribution_id
  WHERE c.contribution_recur_id IS NOT NULL
  UNION
  SELECT contribution_recur_id, id FROM civicrm_membership WHERE contribution_recur_id IS NOT NULL
),
-- what each plan bills or has billed. gap_days = days between its instalments. last_covers_days = how long its last
-- instalment pays for: one gap, or the whole plan when everything was paid in a single instalment
plan_period AS (
  SELECT y.plan_id, y.first_due, y.last_due, y.paid_instalments, LEAST(COALESCE(y.average_gap, y.frequency_days), y.frequency_days) AS gap_days,
    CASE WHEN y.n = 1 THEN y.frequency_days * GREATEST(COALESCE(y.installments, 1), 1)
      ELSE LEAST(COALESCE(y.average_gap, y.frequency_days), y.frequency_days) END AS last_covers_days
  FROM (
    SELECT x.plan_id, x.n, x.first_due, x.last_due, x.paid_instalments, cr.installments,
      CASE WHEN x.n > 1 AND x.last_due > x.first_due THEN DATEDIFF(x.last_due, x.first_due) / (x.n - 1) END AS average_gap,
      cr.frequency_interval * CASE cr.frequency_unit WHEN 'day' THEN 1 WHEN 'week' THEN 7 WHEN 'month' THEN 30.4 ELSE 365 END AS frequency_days
    FROM (
      SELECT c.contribution_recur_id AS plan_id, COUNT(*) AS n, SUM(s.name = 'Completed') AS paid_instalments, DATE(MIN(c.receive_date)) AS first_due, DATE(MAX(c.receive_date)) AS last_due
      FROM civicrm_contribution c
      INNER JOIN status s ON s.grp = 'contribution_status' AND s.id = c.contribution_status_id AND s.name NOT IN ('Cancelled', 'Failed', 'Refunded')
      WHERE c.contribution_recur_id IS NOT NULL
      GROUP BY c.contribution_recur_id
    ) x
    INNER JOIN civicrm_contribution_recur cr ON cr.id = x.plan_id
  ) y
),
paid AS (
  SELECT eft.entity_id AS contribution_id, SUM(ft.total_amount) AS paid
  FROM civicrm_financial_trxn ft
  INNER JOIN civicrm_entity_financial_trxn eft ON eft.financial_trxn_id = ft.id AND eft.entity_table = 'civicrm_contribution'
  INNER JOIN status s ON s.grp = 'contribution_status' AND s.id = ft.status_id AND s.name IN ('Completed', 'Refunded')
  WHERE ft.is_payment = 1
  GROUP BY eft.entity_id
),
instalment AS (
  SELECT c.id AS instalment_id, c.contact_id, cr.id AS plan_id, rs.name AS plan_status, DATE(cr.start_date) AS plan_start,
    DATE(c.receive_date) AS due, cs.name AS instalment_status, c.currency, c.total_amount, COALESCE(p.paid, 0) AS paid,
    c.total_amount - COALESCE(p.paid, 0) AS owed, mandate.mandate_id, mandate.mandate_status, c.is_test
  FROM civicrm_contribution c
  INNER JOIN civicrm_contribution_recur cr ON c.contribution_recur_id = cr.id
  INNER JOIN civicrm_value_external_dd_mandate_information mandate ON cr.id = mandate.entity_id
  INNER JOIN civicrm_value_payment_plan_extra_attributes ppea ON cr.id = ppea.entity_id
  LEFT JOIN civicrm_value_external_dd_payment_information epi ON c.id = epi.entity_id
  LEFT JOIN status rs ON rs.grp = 'contribution_recur_status' AND rs.id = cr.contribution_status_id
  INNER JOIN status cs ON cs.grp = 'contribution_status' AND cs.id = c.contribution_status_id
  LEFT JOIN paid p ON p.contribution_id = c.id
  WHERE mandate.mandate_id IS NOT NULL AND mandate.mandate_id <> ''
    AND (ppea.is_active = 0 OR ppea.is_active IS NULL)
    AND cr.contribution_status_id NOT IN (SELECT id FROM status WHERE grp = 'contribution_recur_status' AND name IN ('Cancelled', 'Failed'))
    AND cs.name IN ('Pending', 'Partially paid')
    AND (epi.payment_in_progress = 0 OR epi.payment_in_progress IS NULL)
    AND c.total_amount > COALESCE(p.paid, 0)
),
-- other plans, not Cancelled or Failed, that are paid with the same mandate
shared AS (
  SELECT i.plan_id, GROUP_CONCAT(DISTINCT cr.id ORDER BY cr.id SEPARATOR ' ') AS other_plans
  FROM (SELECT DISTINCT plan_id, mandate_id FROM instalment) i
  INNER JOIN civicrm_value_external_dd_mandate_information m ON m.mandate_id = i.mandate_id AND m.entity_id <> i.plan_id
  INNER JOIN civicrm_contribution_recur cr ON cr.id = m.entity_id
  WHERE cr.contribution_status_id NOT IN (SELECT id FROM status WHERE grp = 'contribution_recur_status' AND name IN ('Cancelled', 'Failed'))
  GROUP BY i.plan_id
),
-- the plans that replaced it on the same membership, and whether one bills the period this instalment is for.
-- Usually a later plan, but a membership can also point back to an older plan that has Is Active = Yes.
newer AS (
  SELECT DISTINCT i.instalment_id, i.plan_id, n.plan_id AS newer_plan,
    COALESCE(ns.name NOT IN ('Cancelled', 'Failed')
      -- it only charges the member twice if that plan has been paid, or has a mandate to collect with
      AND (np.paid_instalments > 0 OR nm.mandate_id <> '')
      AND DATEDIFF(np.first_due, i.due) < op.gap_days / 2
      AND DATEDIFF(i.due, np.last_due) + op.gap_days / 2 < np.last_covers_days, 0) AS same_period
  FROM instalment i
  INNER JOIN plan_period op ON op.plan_id = i.plan_id
  INNER JOIN plan_membership o ON o.plan_id = i.plan_id
  INNER JOIN plan_membership n ON n.membership_id = o.membership_id AND n.plan_id <> i.plan_id
  LEFT JOIN civicrm_value_payment_plan_extra_attributes na ON na.entity_id = n.plan_id
  INNER JOIN civicrm_contribution_recur nr ON nr.id = n.plan_id
  LEFT JOIN status ns ON ns.grp = 'contribution_recur_status' AND ns.id = nr.contribution_status_id
  LEFT JOIN plan_period np ON np.plan_id = n.plan_id
  LEFT JOIN civicrm_value_external_dd_mandate_information nm ON nm.entity_id = n.plan_id
  WHERE n.plan_id > i.plan_id OR na.is_active = 1
),
replaced AS (
  SELECT instalment_id, COALESCE(MIN(CASE WHEN newer_plan > plan_id THEN newer_plan END), MIN(newer_plan)) AS replaced_by, MAX(same_period) AS same_period,
    GROUP_CONCAT(CASE WHEN same_period THEN newer_plan END ORDER BY newer_plan SEPARATOR ' ') AS same_period_plans
  FROM newer
  GROUP BY instalment_id
)
SELECT DATABASE() AS site_database, i.contact_id, i.plan_id, i.plan_status, i.plan_start, i.instalment_id, i.due, i.instalment_status,
  i.currency, i.total_amount, i.paid, i.owed,
  CASE WHEN i.mandate_status = 0 THEN 'only if the mandate is active at GoCardless' WHEN i.mandate_status = 2 THEN 'once the mandate is active' WHEN i.due <= CURDATE() THEN 'first run' ELSE 'when due' END AS taken,
  CASE i.mandate_status WHEN 0 THEN 'Inactive' WHEN 1 THEN 'Active' WHEN 2 THEN 'Pending' ELSE 'Not recorded' END AS mandate_status,
  r.replaced_by, DATE(rr.start_date) AS replaced_by_start, rrs.name AS replaced_by_status,
  IF(r.same_period = 1, 'YES: would be charged twice', 'no') AS other_plan_covers_same_period,
  r.same_period_plans,
  CASE WHEN r.replaced_by IS NULL THEN NULL WHEN rm.mandate_id <> '' OR rp.paid_instalments > 0 THEN 'yes' ELSE 'NO: it has no mandate and was never paid' END AS replaced_by_can_collect,
  sh.other_plans AS mandate_also_used_by,
  IF(sh.other_plans IS NULL, 'cancel the plan', 'cancel the instalment only, NOT the plan') AS if_not_collecting,
  IF(i.is_test = 1, 'yes', 'no') AS is_test
FROM instalment i
LEFT JOIN replaced r ON r.instalment_id = i.instalment_id
LEFT JOIN shared sh ON sh.plan_id = i.plan_id
LEFT JOIN civicrm_contribution_recur rr ON rr.id = r.replaced_by
LEFT JOIN civicrm_value_external_dd_mandate_information rm ON rm.entity_id = r.replaced_by
LEFT JOIN plan_period rp ON rp.plan_id = r.replaced_by
LEFT JOIN status rrs ON rrs.grp = 'contribution_recur_status' AND rrs.id = rr.contribution_status_id
ORDER BY i.contact_id, i.plan_id, i.due, i.instalment_id;

<?php

/**
 * Unit test for PaymentCollectionEvent
 *
 * Tests that only contributions with 'Pending' or 'Partially paid' status
 * are included in the payment collection queries. Cancelled, Completed,
 * and Failed contributions should be excluded.
 *
 * This test is payment processor agnostic and uses a generic Dummy processor.
 *
 * @group headless
 */
class CRM_Automateddirectdebit_Job_DirectDebitEvents_PaymentCollectionEventTest extends BaseHeadlessTest {

  const COLLECT_FROM_INACTIVE_PLANS = 'automateddirectdebit_collect_from_inactive_plans';

  private $contact;
  private $recurringContribution;
  private $paymentProcessor;

  /**
   * Payments the collection job asked the payment processor to take.
   *
   * @var array
   */
  private $collectedPayments = [];

  public function setUp(): void {
    parent::setUp();

    $this->contact = \Civi\Api4\Contact::create()
      ->addValue('contact_type', 'Individual')
      ->addValue('first_name', 'Test')
      ->addValue('last_name', 'Contact')
      ->execute()->first();

    $this->paymentProcessor = $this->createDummyPaymentProcessor();
    $this->recurringContribution = $this->createRecurringContribution('In Progress');
    $this->setupMandateInformation($this->recurringContribution['id'], 'TEST_MANDATE_001', 'bacs');
  }

  public function testPendingContributionIsIncludedInBACSQuery() {
    $contribution = $this->createContribution($this->recurringContribution['id'], 'Pending');
    $this->setupPaymentPlanExtraAttributes($this->recurringContribution['id']);

    $contributionIds = $this->getBACSQueryContributionIds();

    $this->assertTrue(
      in_array($contribution['id'], $contributionIds),
      'Pending contribution should be included in BACS query'
    );
  }

  public function testCancelledContributionIsNotIncludedInBACSQuery() {
    $contribution = $this->createContribution($this->recurringContribution['id'], 'Cancelled');
    $this->setupPaymentPlanExtraAttributes($this->recurringContribution['id']);

    $contributionIds = $this->getBACSQueryContributionIds();

    $this->assertFalse(
      in_array($contribution['id'], $contributionIds),
      'Cancelled contribution should NOT be included in BACS query'
    );
  }

  public function testCompletedContributionIsNotIncludedInBACSQuery() {
    $contribution = $this->createContribution($this->recurringContribution['id'], 'Completed');
    $this->setupPaymentPlanExtraAttributes($this->recurringContribution['id']);

    $contributionIds = $this->getBACSQueryContributionIds();

    $this->assertFalse(
      in_array($contribution['id'], $contributionIds),
      'Completed contribution should NOT be included in BACS query'
    );
  }

  public function testPartiallyPaidContributionIsIncludedInBACSQuery() {
    $contribution = $this->createContribution($this->recurringContribution['id'], 'Partially paid');
    $this->setupPaymentPlanExtraAttributes($this->recurringContribution['id']);

    $contributionIds = $this->getBACSQueryContributionIds();

    $this->assertTrue(
      in_array($contribution['id'], $contributionIds),
      'Partially paid contribution should be included in BACS query'
    );
  }

  public function testPendingContributionIsIncludedInNonBACSQuery() {
    $recurringContribution = $this->createRecurringContribution('In Progress');
    $this->setupMandateInformation($recurringContribution['id'], 'TEST_MANDATE_002', 'sepa_core');

    $contribution = $this->createContribution($recurringContribution['id'], 'Pending');
    $this->setupPaymentPlanExtraAttributes($recurringContribution['id']);

    $contributionIds = $this->getOtherInvoicesQueryContributionIds();

    $this->assertTrue(
      in_array($contribution['id'], $contributionIds),
      'Pending contribution should be included in non-BACS query'
    );
  }

  public function testCancelledContributionIsNotIncludedInNonBACSQuery() {
    $recurringContribution = $this->createRecurringContribution('In Progress');
    $this->setupMandateInformation($recurringContribution['id'], 'TEST_MANDATE_003', 'sepa_core');

    $contribution = $this->createContribution($recurringContribution['id'], 'Cancelled');
    $this->setupPaymentPlanExtraAttributes($recurringContribution['id']);

    $contributionIds = $this->getOtherInvoicesQueryContributionIds();

    $this->assertFalse(
      in_array($contribution['id'], $contributionIds),
      'Cancelled contribution should NOT be included in non-BACS query'
    );
  }

  public function testFailedContributionIsNotIncludedInBACSQuery() {
    $contribution = $this->createContribution($this->recurringContribution['id'], 'Failed');
    $this->setupPaymentPlanExtraAttributes($this->recurringContribution['id']);

    $contributionIds = $this->getBACSQueryContributionIds();

    $this->assertFalse(
      in_array($contribution['id'], $contributionIds),
      'Failed contribution should NOT be included in BACS query'
    );
  }

  public function testRefundedContributionIsNotIncludedInBACSQuery() {
    $contribution = $this->createContribution($this->recurringContribution['id'], 'Refunded');
    $this->setupPaymentPlanExtraAttributes($this->recurringContribution['id']);

    $contributionIds = $this->getBACSQueryContributionIds();

    $this->assertFalse(
      in_array($contribution['id'], $contributionIds),
      'Refunded contribution should NOT be included in BACS query'
    );
  }

  /**
   * Executes the BACS query and returns contribution IDs.
   */
  private function getBACSQueryContributionIds() {
    $paymentCollectionEvent = new CRM_Automateddirectdebit_Job_DirectDebitEvents_PaymentCollectionEvent();
    $query = $paymentCollectionEvent->buildPendingBACSInvoicesQuery();
    $result = CRM_Core_DAO::executeQuery($query->toSQL());

    $contributionIds = [];
    while ($result->fetch()) {
      $contributionIds[] = (int) $result->contribution_id;
    }

    return $contributionIds;
  }

  /**
   * Executes the non-BACS query and returns contribution IDs.
   */
  private function getOtherInvoicesQueryContributionIds() {
    $paymentCollectionEvent = new CRM_Automateddirectdebit_Job_DirectDebitEvents_PaymentCollectionEvent();
    $query = $paymentCollectionEvent->buildPendingOtherInvoicesQuery();
    $result = CRM_Core_DAO::executeQuery($query->toSQL());

    $contributionIds = [];
    while ($result->fetch()) {
      $contributionIds[] = (int) $result->contribution_id;
    }

    return $contributionIds;
  }

  /**
   * Creates a generic Dummy payment processor for testing.
   * This is payment processor agnostic - not tied to GoCardless or any specific provider.
   */
  private function createDummyPaymentProcessor() {
    return \Civi\Api4\PaymentProcessor::create()
      ->addValue('name', 'Test Direct Debit Processor')
      ->addValue('payment_processor_type_id:name', 'Dummy')
      ->addValue('is_active', TRUE)
      ->addValue('is_test', FALSE)
      ->execute()->first();
  }

  /**
   * Creates a recurring contribution with the given status.
   */
  private function createRecurringContribution($status) {
    return \Civi\Api4\ContributionRecur::create()
      ->addValue('contact_id', $this->contact['id'])
      ->addValue('amount', 100)
      ->addValue('currency', 'GBP')
      ->addValue('is_test', FALSE)
      ->addValue('contribution_status_id:name', $status)
      ->addValue('payment_processor_id', $this->paymentProcessor['id'])
      ->execute()->first();
  }

  /**
   * Creates a contribution linked to a recurring contribution.
   *
   * For "Partially paid" status, creates a Pending contribution and makes
   * a partial payment via Payment API (required by CiviCRM).
   */
  private function createContribution($recurringContributionId, $status) {
    $createStatus = ($status === 'Partially paid') ? 'Pending' : $status;

    $contribution = \Civi\Api4\Contribution::create()
      ->addValue('contact_id', $this->contact['id'])
      ->addValue('financial_type_id', 1)
      ->addValue('total_amount', 100)
      ->addValue('currency', 'GBP')
      ->addValue('contribution_recur_id', $recurringContributionId)
      ->addValue('contribution_status_id:name', $createStatus)
      ->addValue('receive_date', date('Y-m-d'))
      ->execute()->first();

    if ($status === 'Partially paid') {
      civicrm_api3('Payment', 'create', [
        'contribution_id' => $contribution['id'],
        'total_amount' => 50,
        'payment_instrument_id' => 'Check',
      ]);
      $contribution = \Civi\Api4\Contribution::get()
        ->addWhere('id', '=', $contribution['id'])
        ->execute()->first();
    }

    return $contribution;
  }

  /**
   * Sets up mandate information for a recurring contribution.
   * Uses generic mandate IDs - not tied to any specific payment processor.
   */
  private function setupMandateInformation($recurringContributionId, $mandateId, $mandateScheme) {
    $query = "INSERT INTO civicrm_value_external_dd_mandate_information (entity_id, mandate_id, mandate_scheme, mandate_status)
              VALUES (%1, %2, NULLIF(%3, ''), 1)
              ON DUPLICATE KEY UPDATE mandate_id = %2, mandate_scheme = NULLIF(%3, ''), mandate_status = 1";
    CRM_Core_DAO::executeQuery($query, [
      1 => [$recurringContributionId, 'Integer'],
      2 => [$mandateId, 'String'],
      3 => [(string) $mandateScheme, 'String'],
    ]);
  }

  /**
   * Sets up payment plan extra attributes for a recurring contribution.
   *
   * @param int $recurringContributionId The recurring contribution ID
   * @param bool $isActive Whether the payment plan is active (default: TRUE)
   */
  private function setupPaymentPlanExtraAttributes($recurringContributionId, $isActive = TRUE) {
    $query = "INSERT INTO civicrm_value_payment_plan_extra_attributes (entity_id, is_active)
              VALUES (%1, %2)
              ON DUPLICATE KEY UPDATE is_active = %2";
    CRM_Core_DAO::executeQuery($query, [
      1 => [$recurringContributionId, 'Integer'],
      2 => [$isActive ? 1 : 0, 'Integer'],
    ]);
  }

  /**
   * Creates a contribution with a specific receive date.
   */
  private function createContributionWithDate($recurringContributionId, $status, $receiveDate) {
    return \Civi\Api4\Contribution::create()
      ->addValue('contact_id', $this->contact['id'])
      ->addValue('financial_type_id', 1)
      ->addValue('total_amount', 100)
      ->addValue('currency', 'GBP')
      ->addValue('contribution_recur_id', $recurringContributionId)
      ->addValue('contribution_status_id:name', $status)
      ->addValue('receive_date', $receiveDate)
      ->execute()->first();
  }

  /**
   * Sets up the payment_in_progress flag for a contribution.
   */
  private function setupPaymentInProgress($contributionId, $inProgress = TRUE) {
    $query = "INSERT INTO civicrm_value_external_dd_payment_information (entity_id, payment_in_progress)
              VALUES (%1, %2)
              ON DUPLICATE KEY UPDATE payment_in_progress = %2";
    CRM_Core_DAO::executeQuery($query, [
      1 => [$contributionId, 'Integer'],
      2 => [$inProgress ? 1 : 0, 'Integer'],
    ]);
  }

  public function testOverdueRecurringContributionIsIncludedInBACSQuery() {
    $recurringContribution = $this->createRecurringContribution('Overdue');
    $this->setupMandateInformation($recurringContribution['id'], 'TEST_MANDATE_OVERDUE', 'bacs');
    $this->setupPaymentPlanExtraAttributes($recurringContribution['id']);

    $contribution = $this->createContribution($recurringContribution['id'], 'Pending');

    $contributionIds = $this->getBACSQueryContributionIds();

    $this->assertTrue(
      in_array($contribution['id'], $contributionIds),
      'Contribution with Overdue recurring status should be included in BACS query'
    );
  }

  public function testPendingRecurringContributionIsIncludedInNonBACSQuery() {
    $recurringContribution = $this->createRecurringContribution('Pending');
    $this->setupMandateInformation($recurringContribution['id'], 'TEST_MANDATE_PENDING', 'sepa_core');
    $this->setupPaymentPlanExtraAttributes($recurringContribution['id']);

    $contribution = $this->createContribution($recurringContribution['id'], 'Pending');

    $contributionIds = $this->getOtherInvoicesQueryContributionIds();

    $this->assertTrue(
      in_array($contribution['id'], $contributionIds),
      'Contribution with Pending recurring status should be included in non-BACS query'
    );
  }

  public function testPendingRecurringContributionIsIncludedInBACSQuery() {
    $recurringContribution = $this->createRecurringContribution('Pending');
    $this->setupMandateInformation($recurringContribution['id'], 'TEST_MANDATE_PENDING_BACS', 'bacs');
    $this->setupPaymentPlanExtraAttributes($recurringContribution['id']);

    $contribution = $this->createContribution($recurringContribution['id'], 'Pending');

    $contributionIds = $this->getBACSQueryContributionIds();

    $this->assertTrue(
      in_array($contribution['id'], $contributionIds),
      'Contribution with Pending recurring status should be included in BACS query'
    );
  }

  public function testCompletedRecurringContributionIsIncludedInBACSQuery() {
    $recurringContribution = $this->createRecurringContribution('Completed');
    $this->setupMandateInformation($recurringContribution['id'], 'TEST_MANDATE_COMPLETED_BACS', 'bacs');
    $this->setupPaymentPlanExtraAttributes($recurringContribution['id']);

    $contribution = $this->createContribution($recurringContribution['id'], 'Pending');

    $contributionIds = $this->getBACSQueryContributionIds();

    $this->assertTrue(
      in_array($contribution['id'], $contributionIds),
      'Contribution with Completed recurring status should be included in BACS query if it has pending contributions'
    );
  }

  public function testCancelledRecurringContributionIsNotIncludedInBACSQuery() {
    $recurringContribution = $this->createRecurringContribution('Cancelled');
    $this->setupMandateInformation($recurringContribution['id'], 'TEST_MANDATE_CANCELLED_BACS', 'bacs');
    $this->setupPaymentPlanExtraAttributes($recurringContribution['id']);

    $contribution = $this->createContribution($recurringContribution['id'], 'Pending');

    $contributionIds = $this->getBACSQueryContributionIds();

    $this->assertFalse(
      in_array($contribution['id'], $contributionIds),
      'Contribution with Cancelled recurring status should NOT be included in BACS query'
    );
  }

  public function testFailedRecurringContributionIsNotIncludedInBACSQuery() {
    $recurringContribution = $this->createRecurringContribution('Failed');
    $this->setupMandateInformation($recurringContribution['id'], 'TEST_MANDATE_FAILED_BACS', 'bacs');
    $this->setupPaymentPlanExtraAttributes($recurringContribution['id']);

    $contribution = $this->createContribution($recurringContribution['id'], 'Pending');

    $contributionIds = $this->getBACSQueryContributionIds();

    $this->assertFalse(
      in_array($contribution['id'], $contributionIds),
      'Contribution with Failed recurring status should NOT be included in BACS query'
    );
  }

  public function testPartiallyPaidContributionIsIncludedInNonBACSQuery() {
    $recurringContribution = $this->createRecurringContribution('In Progress');
    $this->setupMandateInformation($recurringContribution['id'], 'TEST_MANDATE_PARTIAL', 'sepa_core');
    $this->setupPaymentPlanExtraAttributes($recurringContribution['id']);

    $contribution = $this->createContribution($recurringContribution['id'], 'Partially paid');

    $contributionIds = $this->getOtherInvoicesQueryContributionIds();

    $this->assertTrue(
      in_array($contribution['id'], $contributionIds),
      'Partially paid contribution should be included in non-BACS query'
    );
  }

  public function testFailedContributionIsNotIncludedInNonBACSQuery() {
    $recurringContribution = $this->createRecurringContribution('In Progress');
    $this->setupMandateInformation($recurringContribution['id'], 'TEST_MANDATE_FAILED', 'sepa_core');
    $this->setupPaymentPlanExtraAttributes($recurringContribution['id']);

    $contribution = $this->createContribution($recurringContribution['id'], 'Failed');

    $contributionIds = $this->getOtherInvoicesQueryContributionIds();

    $this->assertFalse(
      in_array($contribution['id'], $contributionIds),
      'Failed contribution should NOT be included in non-BACS query'
    );
  }

  public function testCompletedContributionIsNotIncludedInNonBACSQuery() {
    $recurringContribution = $this->createRecurringContribution('In Progress');
    $this->setupMandateInformation($recurringContribution['id'], 'TEST_MANDATE_COMPLETED', 'sepa_core');
    $this->setupPaymentPlanExtraAttributes($recurringContribution['id']);

    $contribution = $this->createContribution($recurringContribution['id'], 'Completed');

    $contributionIds = $this->getOtherInvoicesQueryContributionIds();

    $this->assertFalse(
      in_array($contribution['id'], $contributionIds),
      'Completed contribution should NOT be included in non-BACS query'
    );
  }

  public function testFutureReceiveDateContributionIsNotIncludedInBACSQuery() {
    $this->setupPaymentPlanExtraAttributes($this->recurringContribution['id']);

    $futureDate = date('Y-m-d', strtotime('+7 days'));
    $contribution = $this->createContributionWithDate($this->recurringContribution['id'], 'Pending', $futureDate);

    $contributionIds = $this->getBACSQueryContributionIds();

    $this->assertFalse(
      in_array($contribution['id'], $contributionIds),
      'Contribution with future receive_date should NOT be included in BACS query'
    );
  }

  public function testTodayReceiveDateContributionIsIncludedInBACSQuery() {
    $this->setupPaymentPlanExtraAttributes($this->recurringContribution['id']);

    $today = date('Y-m-d');
    $contribution = $this->createContributionWithDate($this->recurringContribution['id'], 'Pending', $today);

    $contributionIds = $this->getBACSQueryContributionIds();

    $this->assertTrue(
      in_array($contribution['id'], $contributionIds),
      'Contribution with today receive_date should be included in BACS query'
    );
  }

  public function testPastReceiveDateContributionIsIncludedInBACSQuery() {
    $this->setupPaymentPlanExtraAttributes($this->recurringContribution['id']);

    $pastDate = date('Y-m-d', strtotime('-7 days'));
    $contribution = $this->createContributionWithDate($this->recurringContribution['id'], 'Pending', $pastDate);

    $contributionIds = $this->getBACSQueryContributionIds();

    $this->assertTrue(
      in_array($contribution['id'], $contributionIds),
      'Contribution with past receive_date should be included in BACS query'
    );
  }

  public function testPaymentInProgressContributionIsNotIncludedInBACSQuery() {
    $this->setupPaymentPlanExtraAttributes($this->recurringContribution['id']);

    $contribution = $this->createContribution($this->recurringContribution['id'], 'Pending');
    $this->setupPaymentInProgress($contribution['id'], TRUE);

    $contributionIds = $this->getBACSQueryContributionIds();

    $this->assertFalse(
      in_array($contribution['id'], $contributionIds),
      'Contribution with payment_in_progress=1 should NOT be included in BACS query'
    );
  }

  public function testPaymentNotInProgressContributionIsIncludedInBACSQuery() {
    $this->setupPaymentPlanExtraAttributes($this->recurringContribution['id']);

    $contribution = $this->createContribution($this->recurringContribution['id'], 'Pending');
    $this->setupPaymentInProgress($contribution['id'], FALSE);

    $contributionIds = $this->getBACSQueryContributionIds();

    $this->assertTrue(
      in_array($contribution['id'], $contributionIds),
      'Contribution with payment_in_progress=0 should be included in BACS query'
    );
  }

  public function testInactivePaymentPlanContributionIsNotIncludedInBACSQuery() {
    \Civi::settings()->set(self::COLLECT_FROM_INACTIVE_PLANS, FALSE);
    $this->setupPaymentPlanExtraAttributes($this->recurringContribution['id'], FALSE);

    $contribution = $this->createContribution($this->recurringContribution['id'], 'Pending');

    $contributionIds = $this->getBACSQueryContributionIds();

    $this->assertFalse(
      in_array($contribution['id'], $contributionIds),
      'Contribution with inactive payment plan (is_active=0) should NOT be included in BACS query'
    );
  }

  public function testMixedContributionStatusesOnlyReturnsValidOnes() {
    $this->setupPaymentPlanExtraAttributes($this->recurringContribution['id']);

    $pendingContrib = $this->createContribution($this->recurringContribution['id'], 'Pending');
    $partiallyPaidContrib = $this->createContribution($this->recurringContribution['id'], 'Partially paid');
    $cancelledContrib = $this->createContribution($this->recurringContribution['id'], 'Cancelled');
    $completedContrib = $this->createContribution($this->recurringContribution['id'], 'Completed');
    $failedContrib = $this->createContribution($this->recurringContribution['id'], 'Failed');

    $contributionIds = $this->getBACSQueryContributionIds();

    $this->assertTrue(
      in_array($pendingContrib['id'], $contributionIds),
      'Pending contribution should be included'
    );
    $this->assertTrue(
      in_array($partiallyPaidContrib['id'], $contributionIds),
      'Partially paid contribution should be included'
    );
    $this->assertFalse(
      in_array($cancelledContrib['id'], $contributionIds),
      'Cancelled contribution should NOT be included'
    );
    $this->assertFalse(
      in_array($completedContrib['id'], $contributionIds),
      'Completed contribution should NOT be included'
    );
    $this->assertFalse(
      in_array($failedContrib['id'], $contributionIds),
      'Failed contribution should NOT be included'
    );
  }

  /**
   * @dataProvider mandateSchemeProvider
   */
  public function testInstalmentOnInactivePlanIsNotCollectedWhenSettingIsNo($scheme) {
    \Civi::settings()->set(self::COLLECT_FROM_INACTIVE_PLANS, FALSE);
    $plan = $this->createPlan('In Progress', $scheme, FALSE);
    $this->createContribution($plan['id'], 'Pending');

    $this->runPaymentCollectionJob();

    $this->assertSame([], $this->collectedPayments);
  }

  /**
   * @dataProvider mandateSchemeProvider
   */
  public function testInstalmentOnInactivePlanIsCollectedWhenSettingIsYes($scheme) {
    \Civi::settings()->set(self::COLLECT_FROM_INACTIVE_PLANS, TRUE);
    $plan = $this->createPlan('In Progress', $scheme, FALSE);
    $contribution = $this->createContribution($plan['id'], 'Pending');

    $this->runPaymentCollectionJob();

    $this->assertEquals([[$contribution['id'], 100, 'MANDATE_' . $plan['id']]], $this->collectedPayments);
  }

  /**
   * @dataProvider mandateSchemeProvider
   */
  public function testInstalmentOnInactivePlanIsCollectedOnlyOnce($scheme) {
    \Civi::settings()->set(self::COLLECT_FROM_INACTIVE_PLANS, TRUE);
    $plan = $this->createPlan('In Progress', $scheme, FALSE);
    $contribution = $this->createContribution($plan['id'], 'Partially paid');

    $this->runPaymentCollectionJob();
    $this->runPaymentCollectionJob();

    $this->assertEquals([[$contribution['id'], 50, 'MANDATE_' . $plan['id']]], $this->collectedPayments);
  }

  /**
   * @dataProvider mandateSchemeProvider
   */
  public function testInstalmentOnActivePlanIsCollectedWhateverTheSetting($scheme) {
    foreach ([FALSE, TRUE] as $settingValue) {
      \Civi::settings()->set(self::COLLECT_FROM_INACTIVE_PLANS, $settingValue);
      $this->collectedPayments = [];
      $plan = $this->createPlan('In Progress', $scheme, TRUE);
      $contribution = $this->createContribution($plan['id'], 'Pending');

      $this->runPaymentCollectionJob();

      $this->assertEquals([[$contribution['id'], 100, 'MANDATE_' . $plan['id']]], $this->collectedPayments);
    }
  }

  /**
   * @dataProvider stoppedPlanProvider
   */
  public function testInstalmentOnStoppedInactivePlanIsNotCollectedWhenSettingIsYes($scheme, $planStatus) {
    \Civi::settings()->set(self::COLLECT_FROM_INACTIVE_PLANS, TRUE);
    $plan = $this->createPlan($planStatus, $scheme, FALSE);
    $this->createContribution($plan['id'], 'Pending');

    $this->runPaymentCollectionJob();

    $this->assertSame([], $this->collectedPayments);
  }

  public function testInstalmentOnInactivePlanWithoutMandateIsNotCollectedWhenSettingIsYes() {
    \Civi::settings()->set(self::COLLECT_FROM_INACTIVE_PLANS, TRUE);

    $planWithoutMandateRecord = $this->createRecurringContribution('In Progress');
    $this->setupPaymentPlanExtraAttributes($planWithoutMandateRecord['id'], FALSE);
    $this->createContribution($planWithoutMandateRecord['id'], 'Pending');

    $planWithoutMandateId = $this->createPlan('In Progress', 'bacs', FALSE);
    CRM_Core_DAO::executeQuery('UPDATE civicrm_value_external_dd_mandate_information SET mandate_id = NULL WHERE entity_id = %1', [
      1 => [$planWithoutMandateId['id'], 'Integer'],
    ]);
    $this->createContribution($planWithoutMandateId['id'], 'Pending');

    $this->runPaymentCollectionJob();

    $this->assertSame([], $this->collectedPayments);
  }

  /**
   * @dataProvider mandateSchemeProvider
   */
  public function testOnlyDueAndUnpaidInstalmentsOfInactivePlanAreCollectedWhenSettingIsYes($scheme) {
    \Civi::settings()->set(self::COLLECT_FROM_INACTIVE_PLANS, TRUE);
    $plan = $this->createPlan('In Progress', $scheme, FALSE);
    foreach (['Completed', 'Cancelled', 'Failed', 'Refunded'] as $status) {
      $this->createContribution($plan['id'], $status);
    }
    $this->createContributionWithDate($plan['id'], 'Pending', date('Y-m-d', strtotime('+1 day')));
    $inProgress = $this->createContribution($plan['id'], 'Pending');
    $this->setupPaymentInProgress($inProgress['id'], TRUE);
    $overdue = $this->createContributionWithDate($plan['id'], 'Pending', date('Y-m-d', strtotime('-60 days')));

    $this->runPaymentCollectionJob();

    $this->assertEquals([[$overdue['id'], 100, 'MANDATE_' . $plan['id']]], $this->collectedPayments);
  }

  /**
   * The list agreed with a client must be what the job really takes.
   */
  public function testClientListMatchesWhatTheJobCollectsFromInactivePlans() {
    \Civi::settings()->set(self::COLLECT_FROM_INACTIVE_PLANS, TRUE);
    foreach (['bacs', 'sepa_core', NULL] as $scheme) {
      $inactivePlan = $this->createPlan('Completed', $scheme, FALSE);
      $this->createContributionWithDate($inactivePlan['id'], 'Pending', date('Y-m-d', strtotime('-3 years')));
      $this->createContribution($inactivePlan['id'], 'Pending');
      $this->createContribution($inactivePlan['id'], 'Partially paid');
      $this->createContribution($inactivePlan['id'], 'Completed');
      $inProgress = $this->createContribution($inactivePlan['id'], 'Pending');
      $this->setupPaymentInProgress($inProgress['id']);

      $cancelledPlan = $this->createPlan('Cancelled', $scheme, FALSE);
      $this->createContribution($cancelledPlan['id'], 'Pending');
    }

    $listed = [];
    foreach ($this->getClientList() as $row) {
      $this->assertSame('first run', $row['taken']);
      $listed[] = [$row['instalment_id'], $row['owed'], 'MANDATE_' . $row['plan_id']];
    }
    $this->runPaymentCollectionJob();

    $this->assertCount(9, $listed);
    $this->assertEqualsCanonicalizing($this->collectedPayments, $listed);
  }

  /**
   * The job does not check the mandate status held in CiviCRM, so the list can't hide these plans.
   */
  public function testClientListIncludesPlansWithMandateThatIsInactiveInCiviCRM() {
    \Civi::settings()->set(self::COLLECT_FROM_INACTIVE_PLANS, TRUE);
    $plan = $this->createPlan('In Progress', 'bacs', FALSE);
    $contribution = $this->createContribution($plan['id'], 'Pending');
    CRM_Core_DAO::executeQuery('UPDATE civicrm_value_external_dd_mandate_information SET mandate_status = 0 WHERE entity_id = %1', [
      1 => [$plan['id'], 'Integer'],
    ]);

    $list = $this->getClientList();
    $this->runPaymentCollectionJob();

    $this->assertEquals([[$contribution['id'], 100, 'MANDATE_' . $plan['id']]], $this->collectedPayments);
    $this->assertCount(1, $list);
    $this->assertEquals($contribution['id'], $list[0]['instalment_id']);
    $this->assertSame('only if the mandate is active at GoCardless', $list[0]['taken']);
  }

  public function testClientListLeavesOutActivePlansAndShowsLaterInstalments() {
    $activePlan = $this->createPlan('In Progress', 'bacs', TRUE);
    $this->createContribution($activePlan['id'], 'Pending');
    $inactivePlan = $this->createPlan('In Progress', 'bacs', FALSE);
    $later = $this->createContributionWithDate($inactivePlan['id'], 'Pending', date('Y-m-d', strtotime('+1 month')));

    $list = $this->getClientList();

    $this->assertEquals([[$later['id'], 'when due']], array_map(function ($row) {
      return [$row['instalment_id'], $row['taken']];
    }, $list));
  }

  public function testClientListWarnsThatAMemberWhoSignedUpTwiceWouldBeChargedTwice() {
    $membership = $this->createMembership();
    $firstPlan = $this->createPlan('In Progress', 'bacs', FALSE);
    $firstInstalment = $this->createContribution($firstPlan['id'], 'Pending');
    $this->linkToMembership($firstInstalment['id'], $membership['id']);
    $this->assertSame('no', $this->getClientList()[0]['other_plan_covers_same_period']);

    $secondPlan = $this->createPlan('In Progress', 'bacs', TRUE);
    $secondInstalment = $this->createContribution($secondPlan['id'], 'Pending');
    $this->linkToMembership($secondInstalment['id'], $membership['id']);

    $list = $this->getClientList();
    $this->assertCount(1, $list);
    $this->assertEquals($firstInstalment['id'], $list[0]['instalment_id']);
    $this->assertEquals($secondPlan['id'], $list[0]['replaced_by']);
    $this->assertSame('YES: would be charged twice', $list[0]['other_plan_covers_same_period']);
  }

  public function testClientListWarnsThatARenewedPlanUsesTheSameMandate() {
    $oldPlan = $this->createPlan('Completed', 'bacs', FALSE);
    $this->createContribution($oldPlan['id'], 'Pending');
    $this->assertSame('cancel the plan', $this->getClientList()[0]['if_not_collecting']);

    $renewedPlan = $this->createPlan('In Progress', 'bacs', TRUE);
    $this->setupMandateInformation($renewedPlan['id'], 'MANDATE_' . $oldPlan['id'], 'bacs');

    $row = $this->getClientList()[0];
    $this->assertEquals($renewedPlan['id'], $row['mandate_also_used_by']);
    $this->assertSame('cancel the instalment only, NOT the plan', $row['if_not_collecting']);
  }

  public function testCollectFromInactivePlansSettingIsYesOnNewInstall() {
    $this->assertTrue((bool) \Civi::settings()->getExplicit(self::COLLECT_FROM_INACTIVE_PLANS));
    $this->assertFalse(
      $this->getExtensionUpgrader()->hasPendingRevisions(),
      'A new install should have no upgrade step left to run, as it would set the setting to No'
    );
  }

  public function testCollectFromInactivePlansSettingIsNoOnExistingSite() {
    \Civi::settings()->revert(self::COLLECT_FROM_INACTIVE_PLANS);
    CRM_Core_BAO_Extension::setSchemaVersion('io.compuco.automateddirectdebit', 1000);

    $this->assertTrue($this->getExtensionUpgrader()->hasPendingRevisions());
    $this->assertFalse(
      (bool) \Civi::settings()->get(self::COLLECT_FROM_INACTIVE_PLANS),
      'The new code should not collect from inactive plans before its upgrade step has run'
    );

    $context = new CRM_Queue_TaskContext();
    $context->log = CRM_Core_Error::createDebugLogger();
    CRM_Automateddirectdebit_Upgrader::_queueAdapter($context, 'io.compuco.automateddirectdebit', 'upgrade_1001');

    $this->assertTrue(\Civi::settings()->hasExplicit(self::COLLECT_FROM_INACTIVE_PLANS));
    $this->assertFalse((bool) \Civi::settings()->get(self::COLLECT_FROM_INACTIVE_PLANS));
  }

  public function testCollectFromInactivePlansSettingIsOnPaymentPlanSettingsPage() {
    $form = new CRM_MembershipExtras_Form_PaymentPlanSettings();
    $form->controller = new CRM_Core_Controller_Simple('CRM_MembershipExtras_Form_PaymentPlanSettings', 'Payment Plan Settings');
    $form->buildQuickForm();

    $field = $form->getElement(self::COLLECT_FROM_INACTIVE_PLANS);

    $this->assertSame('checkbox', $field->getType());
    $this->assertSame('Take payments on plans that are not the latest in their series', $field->getLabel());
  }

  /**
   * @dataProvider settingsPagePermissionProvider
   */
  public function testPaymentPlanSettingsPageAccess($permissions, $isAllowed) {
    CRM_Core_Config::singleton()->userPermissionClass->permissions = $permissions;

    $menuItem = CRM_Core_Menu::get('civicrm/admin/payment_plan_settings');

    $this->assertSame($isAllowed, (bool) CRM_Core_Permission::checkMenuItem($menuItem));
  }

  public function mandateSchemeProvider() {
    return [
      'Bacs' => ['bacs'],
      'SEPA' => ['sepa_core'],
      'PAD' => ['pad'],
      'scheme not recorded' => [NULL],
    ];
  }

  public function stoppedPlanProvider() {
    return [
      'Bacs, Cancelled' => ['bacs', 'Cancelled'],
      'Bacs, Failed' => ['bacs', 'Failed'],
      'SEPA, Cancelled' => ['sepa_core', 'Cancelled'],
      'SEPA, Failed' => ['sepa_core', 'Failed'],
    ];
  }

  public function settingsPagePermissionProvider() {
    return [
      'administer CiviCRM' => [['access CiviCRM', 'administer CiviCRM'], TRUE],
      'administer MembershipExtras' => [['access CiviCRM', 'administer MembershipExtras'], TRUE],
      'neither' => [['access CiviCRM', 'access CiviContribute', 'edit contributions'], FALSE],
    ];
  }

  /**
   * Records the payments the job sends to the payment processor extensions.
   */
  public function hook_automateddirectdebit_PaymentCollectionEvent($contributionData, $chargeAmount, $mandateId) {
    $this->collectedPayments[] = [$contributionData['id'], $chargeAmount, $mandateId];
  }

  private function runPaymentCollectionJob() {
    civicrm_api3('ExternalDirectDebitPaymentCollectionJob', 'run');
  }

  /**
   * Runs the read-only query that lists what the job would take from inactive plans.
   */
  private function getClientList() {
    $query = file_get_contents(CRM_Automateddirectdebit_ExtensionUtil::path('docs/instalments-on-old-plans.sql'));

    return CRM_Core_DAO::executeQuery($query)->fetchAll();
  }

  private function createMembership() {
    $membershipType = \Civi\Api4\MembershipType::create()
      ->addValue('name', 'Test membership type')
      ->addValue('member_of_contact_id', $this->contact['id'])
      ->addValue('financial_type_id', 1)
      ->addValue('duration_unit', 'year')
      ->addValue('duration_interval', 1)
      ->addValue('period_type', 'rolling')
      ->execute()->first();

    return \Civi\Api4\Membership::create()
      ->addValue('contact_id', $this->contact['id'])
      ->addValue('membership_type_id', $membershipType['id'])
      ->execute()->first();
  }

  private function linkToMembership($contributionId, $membershipId) {
    CRM_Core_DAO::executeQuery('INSERT INTO civicrm_membership_payment (membership_id, contribution_id) VALUES (%1, %2)', [
      1 => [$membershipId, 'Integer'],
      2 => [$contributionId, 'Integer'],
    ]);
  }

  private function getExtensionUpgrader() {
    return CRM_Extension_System::singleton()->getMapper()->getUpgrader('io.compuco.automateddirectdebit');
  }

  /**
   * Creates a payment plan with a mandate.
   */
  private function createPlan($status, $mandateScheme, $isActive) {
    $plan = $this->createRecurringContribution($status);
    $this->setupMandateInformation($plan['id'], 'MANDATE_' . $plan['id'], $mandateScheme);
    $this->setupPaymentPlanExtraAttributes($plan['id'], $isActive);

    return $plan;
  }

}

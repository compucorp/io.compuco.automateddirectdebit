<?php

/*
 * Settings Metadata
 */
return [
  'automateddirectdebit_paymentplan_payment_collection_retry_count' => [
    'group_name' => 'MembershipExtras: Payment Plan',
    'group' => 'membershipextras_paymentplan',
    'name' => 'automateddirectdebit_paymentplan_payment_collection_retry_count',
    'title' => 'Payment collection number of retry attempts',
    'type' => 'Integer',
    'html_type' => 'number',
    'quick_form_type' => 'Element',
    'default' => 3,
    'is_required' => TRUE,
    'attributes' => [
      'min' => 0,
    ],
  ],
  'automateddirectdebit_collect_from_inactive_plans' => [
    'group_name' => 'MembershipExtras: Payment Plan',
    'group' => 'membershipextras_paymentplan',
    'name' => 'automateddirectdebit_collect_from_inactive_plans',
    'title' => ts('Take payments on plans that are not the latest in their series'),
    'type' => 'Boolean',
    'html_type' => 'checkbox',
    'quick_form_type' => 'Element',
    // New installs get Yes in CRM_Automateddirectdebit_Upgrader::postInstall(). It can't be the default here:
    // existing sites would start collecting from old plans as soon as this code is live.
    'default' => FALSE,
    'is_required' => FALSE,
  ],
];

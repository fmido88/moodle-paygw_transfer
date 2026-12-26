@paygw @paygw_transfer
Feature: Manage the orders paid by transfer
  In order to help payers whose transfer was not claimed
  As a manager
  I need to see the orders, complete them or delete them

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | manager1 | Manager   | One      | manager1@example.com |
      | student1 | Student   | One      | student1@example.com |
    And the following "role assigns" exist:
      | user     | role    | contextlevel | reference |
      | manager1 | manager | System       |           |
    And the following "courses" exist:
      | fullname | shortname |
      | Course 1 | C1        |
    And the following "core_payment > payment accounts" exist:
      | name     | gateways |
      | Account1 | transfer |
    And a 100 EGP payment enrolment exists in course "C1" using account "Account1"
    And a transfer order exists for "student1" in course "C1"

  Scenario: The orders report lists the order
    Given I log in as "manager1"
    When I visit "/payment/gateway/transfer/orders.php"
    Then I should see "Student One"
    And I should see "Created" in the "Student One" "table_row"
    And I should see "100" in the "Student One" "table_row"
    And I should see "Egyptian Pound" in the "Student One" "table_row"

  Scenario: A manager completes an order without a transfer message
    Given I log in as "manager1"
    And I visit "/payment/gateway/transfer/orders.php"
    When I press "Mark as completed payment" action in the "Student One" report row
    And I press "Save changes"
    Then I should see "Success" in the "Student One" "table_row"
    And the transfer payer "student1" should be enrolled in course "C1"

  @javascript
  Scenario: A manager completes an order with a transfer message
    Given the following transfer messages exist:
      | sender      | amount |
      | 01000000001 | 100    |
    And I log in as "manager1"
    And I visit "/payment/gateway/transfer/orders.php"
    When I press "Mark as completed payment" action in the "Student One" report row
    And I set the field "Select message" to "01000000001"
    And I press "Save changes"
    Then I should see "Success" in the "Student One" "table_row"
    And the transfer payer "student1" should be enrolled in course "C1"
    And "1" used transfer messages should exist

  Scenario: A manager deletes an unpaid order
    Given I log in as "manager1"
    And I visit "/payment/gateway/transfer/orders.php"
    When I press "Delete order" action in the "Student One" report row
    And I should see "Are you sure you want to delete this order?"
    And I press "Continue"
    Then I should not see "Student One" in the "region-main" "region"
    And "0" transfer orders should exist

  Scenario: A student cannot open the orders and messages reports
    When I log in as "student1"
    Then the transfer page "/payment/gateway/transfer/orders.php" should be refused with "You cannot view this report"
    And the transfer page "/payment/gateway/transfer/result.php" should be refused with "you do not currently have permissions to do that"

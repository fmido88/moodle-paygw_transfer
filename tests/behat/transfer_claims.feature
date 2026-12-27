@paygw @paygw_transfer
Feature: Wait for a transfer message that is not received yet
  In order to pay even if the message is late
  As a student
  I need my data to be saved, completed when the message comes and shown to me

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | student1 | Student   | One      | student1@example.com |
      | student2 | Student   | Two      | student2@example.com |
      | manager1 | Manager   | One      | manager1@example.com |
    And the following "role assigns" exist:
      | user     | role    | contextlevel | reference |
      | manager1 | manager | System       |           |
    And the following "courses" exist:
      | fullname | shortname |
      | Course 1 | C1        |
    And the following "core_payment > payment accounts" exist:
      | name     | gateways |
      | Account1 | transfer |
    And the following config values are set as admin:
      | secret       | behatsecret | paygw_transfer |
      | limitbetween | 0           | paygw_transfer |
    And a 100 EGP payment enrolment exists in course "C1" using account "Account1"

  Scenario: A payment is completed when its message arrives
    Given I log in as "student1"
    And I am on the transfer pay page of "student1" for course "C1"
    And I set the field "Gateway" to "InstaPay"
    And I set the following fields to these values:
      | InstaPay Address (without @instapay) | test.payer |
      | Exact Amount                         | 100        |
    And I press "Submit"
    And I should see "We did not receive the message of this transfer yet."
    And I should see "Waiting for the message"
    And the transfer payer "student1" should not be enrolled in course "C1"
    When the transfer webhook receives:
      | message | You have received 100 EGP from test.payer@instapay |
      | secret  | behatsecret                                        |
    And the transfer webhook should answer "200"
    And I run all adhoc tasks
    Then the transfer payer "student1" should be enrolled in course "C1"
    And "1" used transfer messages should exist
    And I visit "/payment/gateway/transfer/transfers.php"
    And I should not see "Waiting for the message"
    And I should see "Completed"
    And I should not see "You have received 100 EGP"

  Scenario: Two students ask for the same transfer and a manager decides
    Given I log in as "student1"
    And I am on the transfer pay page of "student1" for course "C1"
    And I set the field "Gateway" to "Mobile Wallet"
    And I set the following fields to these values:
      | Sender number | 01000000001 |
      | Exact Amount  | 100         |
    And I press "Submit"
    And I log out
    And I log in as "student2"
    And I am on the transfer pay page of "student2" for course "C1"
    And I set the field "Gateway" to "Mobile Wallet"
    And I set the following fields to these values:
      | Sender number | 01000000001 |
      | Exact Amount  | 100         |
    And I press "Submit"
    And I log out
    And the transfer webhook receives:
      | message | Received EGP100.00 from 01000000001 to Mobile Account Number 7215. Ref: 018146640001 Available Balance: 820.46 |
      | secret  | behatsecret                                                                                                    |
    When I run all adhoc tasks
    Then the transfer payer "student1" should not be enrolled in course "C1"
    And the transfer payer "student2" should not be enrolled in course "C1"
    And "1" unused transfer messages should exist
    And I log in as "manager1"
    And I visit "/payment/gateway/transfer/claims.php"
    And I should see "Another user asked for the same transfer"

  @enrol_wallet
  Scenario: Only a user with the special capability can make an expired transfer valid again
    Given the following transfer messages exist:
      | sender     | amount | days |
      | test.payer | 100    | 8    |
    And I log in as "manager1"
    And I visit "/payment/gateway/transfer/result.php"
    And I should see "test.payer"
    And I should not see "Make valid again"
    And I log out
    And the following "role capability" exists:
      | role                    | manager |
      | paygw/transfer:unexpire | allow   |
    And I log in as "manager1"
    And I visit "/payment/gateway/transfer/result.php"
    And I should see "Make valid again"
    When I click on "Make valid again" "link"
    And I press "Continue"
    Then I should not see "Make valid again"
    And I should see "test.payer"

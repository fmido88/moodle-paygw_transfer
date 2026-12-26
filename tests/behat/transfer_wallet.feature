@paygw @paygw_transfer @enrol_wallet
Feature: Use transfers together with the wallet
  In order to have a balance on the site
  As a user
  I need to top up my wallet by a transfer and to see the received transfers

  Background:
    Given the "enrol_wallet" plugin is installed
    And the following "users" exist:
      | username | firstname | lastname | email                |
      | manager1 | Manager   | One      | manager1@example.com |
      | student1 | Student   | One      | student1@example.com |
    And the following "role assigns" exist:
      | user     | role    | contextlevel | reference |
      | manager1 | manager | System       |           |
    And the following config values are set as admin:
      | enablecredit | 1 | paygw_transfer |
      | limitbetween | 0 | paygw_transfer |

  Scenario: A user tops up the wallet with a transfer
    Given the following transfer messages exist:
      | sender      | amount |
      | 01000000001 | 100    |
    And I log in as "student1"
    And I visit "/payment/gateway/transfer/credit.php"
    And I should see "After sending credit to number"
    When I set the field "Gateway" to "Mobile Wallet"
    And I set the following fields to these values:
      | Sender number | 01000000001 |
      | Exact Amount  | 100         |
    And I press "Submit"
    Then I should see "Transaction complete and you wallet charged by 100"
    And I should see "Your balance now is: 100"
    And "1" used transfer messages should exist

  Scenario: The messages report lists the received transfers
    Given the following transfer messages exist:
      | sender      | amount | done |
      | 01000000001 | 100    | 0    |
      | test.payer  | 200    | 1    |
    And I log in as "manager1"
    When I visit "/payment/gateway/transfer/result.php"
    Then I should see "01000000001"
    And I should see "test.payer"
    And I should see "You have received 100 EGP from 01000000001"

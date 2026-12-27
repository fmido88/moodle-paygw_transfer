@paygw @paygw_transfer
Feature: Pay for a course by a transfer to a mobile wallet or InstaPay
  In order to enter a course without a card
  As a student
  I need to claim the transfer I made by writing its data

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | student1 | Student   | One      | student1@example.com |
      | student2 | Student   | Two      | student2@example.com |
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

  @javascript
  Scenario: Pay from the course page with a mobile wallet transfer received by the webhook
    Given the transfer webhook receives:
      | message | Received EGP100.00 from 01000000001 to Mobile Account Number 7215. Ref: 018146640001 Available Balance: 820.46 |
      | secret  | behatsecret                                                                                                    |
    And the transfer webhook should answer "200"
    And I am on the "Course 1" "course" page logged in as "student1"
    And I press "Select payment type"
    And I should see "Transfer" in the "Select payment type" "dialogue"
    And I click on "Proceed" "button" in the "Select payment type" "dialogue"
    And I wait until "Exact Amount" "field" exists
    And I should see "Pay by transfer to mobile wallet or instapay"
    When I set the field "Gateway" to "Mobile Wallet"
    And I set the following fields to these values:
      | Sender number | 01000000001 |
      | Exact Amount  | 100         |
    And I press "Submit"
    Then I should see "Payment successful"
    And the transfer payer "student1" should be enrolled in course "C1"
    And "1" used transfer messages should exist

  Scenario: Pay with an InstaPay transfer received by the webhook
    Given the transfer webhook receives:
      | message | You have received 100 EGP from test.payer@instapay |
      | secret  | behatsecret                                        |
    And the transfer webhook should answer "200"
    And I log in as "student1"
    And I am on the transfer pay page of "student1" for course "C1"
    When I set the field "Gateway" to "InstaPay"
    And I set the following fields to these values:
      | InstaPay Address (without @instapay) | test.payer |
      | Exact Amount                         | 100        |
    And I press "Submit"
    Then I should see "Payment successful"
    And the transfer payer "student1" should be enrolled in course "C1"
    And "1" used transfer messages should exist

  Scenario: A wallet transfer cannot be claimed without the sender number
    Given the following transfer messages exist:
      | sender      | amount |
      | 01000000001 | 100    |
    And I log in as "student1"
    And I am on the transfer pay page of "student1" for course "C1"
    When I set the field "Gateway" to "Mobile Wallet"
    And I set the field "Exact Amount" to "100"
    And I press "Submit"
    Then I should see "Sender is required, mobile number in case of wallet transfer"
    And I should not see "Payment successful"
    And "1" unused transfer messages should exist
    And the transfer payer "student1" should not be enrolled in course "C1"

  Scenario: An InstaPay transfer cannot be claimed without the address
    Given the following transfer messages exist:
      | sender     | amount |
      | test.payer | 100    |
    And I log in as "student1"
    And I am on the transfer pay page of "student1" for course "C1"
    When I set the field "Gateway" to "InstaPay"
    And I set the field "Exact Amount" to "100"
    And I press "Submit"
    Then I should see "Address is required, InstaPay payment address without @instapay"
    # Nothing is left of this address after cleaning.
    And I set the field "InstaPay Address (without @instapay)" to "@instapay"
    And I press "Submit"
    And I should see "Address is required, InstaPay payment address without @instapay"
    And "1" unused transfer messages should exist
    And the transfer payer "student1" should not be enrolled in course "C1"

  Scenario: After too many tries the user has to wait, even with the right data
    Given the following config values are set as admin:
      | limitbetween | 3600 | paygw_transfer |
      | maxtries     | 1    | paygw_transfer |
    And the following transfer messages exist:
      | sender      | amount |
      | 01000000001 | 100    |
    And I log in as "student1"
    And I am on the transfer pay page of "student1" for course "C1"
    And I set the field "Gateway" to "Mobile Wallet"
    And I set the following fields to these values:
      | Sender number | 01000000001 |
      | Exact Amount  | 120         |
    And I press "Submit"
    And I should see "We did not receive the message of this transfer yet."
    And I am on the transfer pay page of "student1" for course "C1"
    When I set the field "Gateway" to "Mobile Wallet"
    And I set the following fields to these values:
      | Sender number | 01000000001 |
      | Exact Amount  | 100         |
    And I press "Submit"
    Then I should see "Cannot use this feature now"
    And "1" unused transfer messages should exist
    And the transfer payer "student1" should not be enrolled in course "C1"

  Scenario: A used transfer cannot pay for a second student
    Given the following transfer messages exist:
      | sender      | amount |
      | 01000000001 | 100    |
    And I log in as "student1"
    And I am on the transfer pay page of "student1" for course "C1"
    And I set the field "Gateway" to "Mobile Wallet"
    And I set the following fields to these values:
      | Sender number | 01000000001 |
      | Exact Amount  | 100         |
    And I press "Submit"
    And I should see "Payment successful"
    And I log out
    And I log in as "student2"
    And I am on the transfer pay page of "student2" for course "C1"
    When I set the field "Gateway" to "Mobile Wallet"
    And I set the following fields to these values:
      | Sender number | 01000000001 |
      | Exact Amount  | 100         |
    And I press "Submit"
    Then I should see "This transaction has been used before"
    And the transfer payer "student2" should not be enrolled in course "C1"

  Scenario: A paid order refuses a second transfer and leaves it unused
    Given the following transfer messages exist:
      | sender      | amount |
      | 01000000001 | 100    |
      | 01100000002 | 100    |
    And I log in as "student1"
    And I am on the transfer pay page of "student1" for course "C1"
    And I set the field "Gateway" to "Mobile Wallet"
    And I set the following fields to these values:
      | Sender number | 01000000001 |
      | Exact Amount  | 100         |
    And I press "Submit"
    And I should see "Payment successful"
    When I am on the transfer pay page of "student1" for course "C1"
    And I set the field "Gateway" to "Mobile Wallet"
    And I set the following fields to these values:
      | Sender number | 01100000002 |
      | Exact Amount  | 100         |
    And I press "Submit"
    Then I should see "This order is already paid. Your transfer was not used."
    And "1" used transfer messages should exist
    And "1" unused transfer messages should exist

  @enrol_wallet
  Scenario: Topping up the wallet by transfer is refused while it is disabled
    Given the following config values are set as admin:
      | enablecredit | 0 | paygw_transfer |
    When I log in as "student1"
    Then the transfer page "/payment/gateway/transfer/credit.php" should be refused with "Topping up the wallet by transfer is not enabled."

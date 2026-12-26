@paygw @paygw_transfer
Feature: Receive the transfer messages forwarded to the webhook
  In order to let the payers claim their transfers
  As the site
  I need to store only the messages sent with the secret key, once each

  Background:
    Given the following config values are set as admin:
      | secret | behatsecret | paygw_transfer |

  Scenario: A message with the secret key in the request body is stored
    When the transfer webhook receives:
      | message | Received EGP250.00 from 01000000001 to Mobile Account Number 7215. Ref: 018146640001 Available Balance: 820.46 |
      | secret  | behatsecret                                                                                                    |
    Then the transfer webhook should answer "200"
    And "1" unused transfer messages should exist
    And a transfer message of "250" from "01000000001" should exist

  Scenario: A message with a wrong secret key is refused and not stored
    When the transfer webhook receives:
      | message | You have received 100 EGP from 01000000001 |
      | secret  | wrongsecret                                |
    Then the transfer webhook should answer "400"
    And "0" transfer messages should exist

  Scenario: A message without the secret key is refused and not stored
    When the transfer webhook receives:
      | message | You have received 100 EGP from 01000000001 |
    Then the transfer webhook should answer "400"
    And "0" transfer messages should exist

  Scenario: The same message forwarded twice is stored once
    Given the transfer webhook receives:
      | message | Received EGP100.00 from 01000000001 to Mobile Account Number 7215. Ref: 018146640002 Available Balance: 820.46 |
      | secret  | behatsecret                                                                                                    |
    And the transfer webhook should answer "200"
    When the transfer webhook receives:
      | message | Received EGP100.00 from 01000000001 to Mobile Account Number 7215. Ref: 018146640002 Available Balance: 820.46 |
      | secret  | behatsecret                                                                                                    |
    Then the transfer webhook should answer "200"
    And "1" transfer messages should exist

  Scenario: An amount with a thousands separator is stored as a whole number
    When the transfer webhook receives:
      | message | Received EGP1,500.00 from 01000000001 to Mobile Account Number 7215. Ref: 018146640003 Available Balance: 9,820.46 |
      | secret  | behatsecret                                                                                                        |
    Then the transfer webhook should answer "200"
    And "1" transfer messages should exist
    And a transfer message of "1500" from "01000000001" should exist

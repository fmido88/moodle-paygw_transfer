@paygw @paygw_transfer
Feature: Tell the other sites that a transfer is used
  In order to not use the same transfer in two sites
  As the site
  I need the other sites to mark their copy of the message as used

  Background:
    Given the following config values are set as admin:
      | enablewebservices        | 1    |
      | webserviceprotocols      | rest |
      | curlsecurityblockedhosts |      |
      | curlsecurityallowedport  |      |
    And the following "users" exist:
      | username | firstname | lastname | email            |
      | syncuser | Sync      | User     | sync@example.com |
    And the following "roles" exist:
      | shortname    | name          |
      | transfersync | Transfer sync |
    And the following "role assigns" exist:
      | user     | role         | contextlevel | reference |
      | syncuser | transfersync | System       |           |
    And the following "permission overrides" exist:
      | capability          | permission | role         | contextlevel | reference |
      | webservice/rest:use | Allow      | transfersync | System       |           |
    And the following "core_webservice > Tokens" exist:
      | user     | service  |
      | syncuser | transfer |
    And the following transfer messages exist:
      | sender      | amount |
      | 01012345678 | 100    |

  Scenario: The message is marked as used through the web service
    Given the following "permission overrides" exist:
      | capability              | permission | role         | contextlevel | reference |
      | paygw/transfer:markdone | Allow      | transfersync | System       |           |
    When the web service token of "syncuser" is used to sync the transfer of "100" from "01012345678"
    Then the transfer sync should answer "done"
    And "1" used transfer messages should exist

  Scenario: A token of a user who cannot mark transfers is refused
    When the web service token of "syncuser" is used to sync the transfer of "100" from "01012345678"
    Then the transfer sync should be refused with "you do not currently have permissions to do that"
    And "1" unused transfer messages should exist

  Scenario: A wrong line in the other sites is not saved
    # The settings of a gateway need moodle/site:config, a manager cannot open them.
    Given I log in as "admin"
    And I visit "/admin/settings.php?section=paymentgatewaytransfer"
    When I set the field "Other sites" to "https://other.example.com"
    And I press "Save changes"
    Then I should see "Each line must be a url then a token, separated by a space. Check line: 1"
    And I visit "/admin/settings.php?section=paymentgatewaytransfer"
    And the field "Other sites" matches value ""

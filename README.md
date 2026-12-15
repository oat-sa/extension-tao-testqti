# extension-tao-testqti

[![codecov](https://codecov.io/gh/oat-sa/extension-tao-testqti/branch/master/graph/badge.svg?token=L2pTXu17kz)](https://codecov.io/gh/oat-sa/extension-tao-testqti)

Extension to create QTI tests into TAO

## About the new test runner

The new test runner uses now a more consistent format for the config, but a mapping is made to convert the current server config to the new format. So if new entries are added to current config, the class has to be updated to support this new entry.

Now the review plugin is related to the item categories, so the category `x-tao-option-reviewScreen` need to be set on each navigable item. The mark for review button is related to the category `x-tao-option-markReview`

Here is a list of known category options:

| Option                            | Description                                                                   |
| --------------------------------- | ----------------------------------------------------------------------------- |
| `x-tao-option-reviewScreen`       | Enable the review/navigation panel                                            |
| `x-tao-option-markReview`         | Enable the mark for review button when the review/navigation panel is enabled |
| `x-tao-option-exit`               | Allow to finish and exit the test                                             |
| `x-tao-option-nextSection`        | Enable the next section button                                                |
| `x-tao-option-nextSectionWarning` | Enable the next section button, display a confirm message                     |
| `x-tao-proctored-auto-pause`      | Enable autopause before entering the next section                             |

## REST API

[QTI Test REST API](https://editor.swagger.io/?url=https%3A%2F%2Fraw.githubusercontent.com%2Foat-sa%2Fextension-tao-testqti%2Fmaster%2Fdoc%2Fswagger.json)

## Results variables transmission

Provided by triggering corresponding events

```PHP
oat\taoQtiTest\models\event\ResultItemVariablesTransmissionEvent::class
oat\taoQtiTest\models\event\ResultTestVariablesTransmissionEvent::class
```

Asynchronous handling of this event can be provided by running next command

```bash
php index.php 'oat\taoQtiTest\scripts\tools\ResultVariableTransmissionEvenHandlerSwitcher' --class 'oat\taoQtiTest\models\classes\eventHandler\ResultTransmissionEventHandler\AsynchronousResultTransmissionEventHandler'
```

or manually updating DI config file `taoQtiTest/ResultTransmissionEventHandler` by next code

```PHP
<?php
/**
 * Default config header created during install
 */

return new oat\taoQtiTest\models\classes\eventHandler\ResultTransmissionEventHandler\AsynchronousResultTransmissionEventHandler();
```

## Enable late submission for timed items

From the TAO installation root, preview changes across all tests.

```bash
php index.php 'oat\taoQtiTest\scripts\cli\EnableItemLateSubmission' --dry-run
```

Add `--test-id 'TEST_URI_OR_LOCAL_ID'` to target a single test.

Run live updates during a maintenance window with all other writes to QTI test definitions paused, including
authoring saves, imports, and scheduled jobs. Run one instance of the command at a time. Remove `--dry-run` to
apply the updates.

The command enables **Late submission allowed** for section and item timers with a positive minimum or maximum duration.
It reports progress, updated timers, the number of item references affected, and any errors. An updated section timer
counts all item references in that section, including nested sections. Each reference counts once per test, even when
both its section timer and its own timer change. Each test is saved only when a checkbox needs to change, so the
command can be rerun after fixing a reported error.

Republish the updated tests into delivery manually to apply the setting to deliveries.

## Environment variables

| Var                                                      | Description                                                                                                                                                                                                                                                   |
| -------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| FEATURE_FLAG_FORCE_DISPLAY_TEST_ITEM_FEEDBACK            | Even if itemSessionControl `showFeedback` option is false, show item feedback modal                                                                                                                                                                           |
| FEATURE_FLAG_PAUSE_CONCURRENT_SESSIONS                   | When set, forces restoring the timers state from the browser storage on test init                                                                                                                                                                             |
| FEATURE_FLAG_MAINTAIN_RESTARTED_DELIVERY_EXECUTION_STATE | Typed environment variable, controlling whether a delivery execution state should be kept as is or reset each time it starts. If `"false"` the state will be reset on each restart. Default behavior. If `"true"` the state will be maintained upon a restart |
| FEATURE_FLAG_TIMEOUT_PERMANENT_LATE_SUBMISSION           | When true, timeout transitions are treated as late submissions and item responses are automatically saved/persisted regardless of itemSessionControl allowLateSubmission. Default: false.                                                                     |

# Weekly digest: qualified pipeline (CLA-419 / OPP-008)

Adds a Monday-morning email listing the qualified pipeline to active,
confirmed `DigestRecipient` rows. It adds no highlighted/immediate-alert
channel, no Filament UI for recipients, no scheduler registration, and no
change to `Modules/Performance`'s Watchdog report or `Modules/Mailing`'s
campaign infrastructure. It depends on CLA-417 (evaluations to query) and
CLA-410 (`DigestRecipient`); it does not depend on CLA-415.

## Requirements

### Requirement D1: Only active, confirmed recipients ever receive the digest

The system MUST send the digest only to `DigestRecipient` rows with
`is_active = true` and a non-null `confirmed_at`. When no such row exists,
the system MUST send zero emails and create zero delivery records.

#### Scenario: No active recipients sends nothing

- GIVEN no `DigestRecipient` row is active and confirmed
- WHEN the digest command runs
- THEN no email SHALL be sent
- AND no `OpportunityDigestDelivery` row SHALL be created

#### Scenario: An inactive recipient is skipped

- GIVEN a `DigestRecipient` row with `is_active = false`
- WHEN the digest command runs
- THEN that recipient SHALL NOT receive an email

### Requirement D2: No real network call in any automated test

Every automated test covering the digest MUST fake mail delivery. No test
MUST perform a real SMTP/API send.

#### Scenario: A test run sends no real mail

- GIVEN any feature test exercising the digest command
- WHEN the test runs
- THEN mail delivery SHALL be faked
- AND no live transport SHALL be contacted

### Requirement D3: A recipient never receives two digests for the same period

The system MUST NOT send a second digest to the same recipient for a
period that already has a successful (`sent`) delivery record for that
recipient.

#### Scenario: Re-running the command for an already-sent period is idempotent

- GIVEN a recipient already has a `sent` delivery record for period `P`
- WHEN the digest command runs again for period `P`
- THEN no new email SHALL be sent to that recipient
- AND no new delivery record SHALL be created for that recipient and period

#### Scenario: A prior failure does not block a retry

- GIVEN a recipient has a `failed` delivery record for period `P` and no
  `sent` record for that period
- WHEN the digest command runs again for period `P`
- THEN the system SHALL attempt to send again

### Requirement D4: Only qualified opportunities appear in the digest

The system MUST include an opportunity only when its latest evaluation
reached tier `Scored`, its latest notice is not `Cancelled` or `Complete`,
its submission deadline (if any) has not passed, and it has no `Won`,
`Lost`, or `NoBid` decision recorded against it.

#### Scenario: An opportunity without an evaluation is excluded

- GIVEN an opportunity with no recorded evaluation
- WHEN the qualified-pipeline content is built
- THEN that opportunity SHALL NOT appear in it

#### Scenario: A decided opportunity is excluded

- GIVEN an opportunity with a `Won`, `Lost`, or `NoBid` decision recorded
- WHEN the qualified-pipeline content is built
- THEN that opportunity SHALL NOT appear in it

### Requirement D5: Contract value is never presented as profit

The system MUST label an opportunity's monetary value as a contract value
and MUST NOT present it as profit, margin, or guaranteed benefit.

#### Scenario: The rendered digest never equates value with profit

- GIVEN an opportunity with a known contract value included in the digest
- WHEN the digest is rendered
- THEN the value SHALL be labelled as contract value
- AND SHALL NOT be labelled or implied as profit or margin

### Requirement D6: Every send attempt is recorded, without leaking recipient PII

The system MUST record one delivery row per send attempt (success or
failure). A failure record MUST NOT contain the recipient's decrypted
name or email address.

#### Scenario: A successful send is recorded

- GIVEN a qualified, active, confirmed recipient
- WHEN the digest is sent successfully
- THEN a delivery row with status `sent` SHALL be created for that
  recipient and period

#### Scenario: A failed send is recorded without recipient PII

- GIVEN a send attempt that raises an exception
- WHEN the failure is recorded
- THEN a delivery row with status `failed` SHALL be created
- AND its error message SHALL NOT contain the recipient's plaintext name
  or email address

### Requirement D7: Recipients deactivate independently

The system MUST allow deactivating one recipient without affecting any
other recipient's delivery.

#### Scenario: Deactivating one recipient does not affect another

- GIVEN two active, confirmed recipients
- WHEN one is deactivated
- THEN the next digest run SHALL send only to the recipient still active

### Requirement D8: The command is dispatchable but not scheduled

The system MUST register the digest command so it can be run manually or
via a future explicit scheduler change, and MUST NOT register it on the
scheduler as part of this change.

#### Scenario: The command exists but is absent from the schedule

- GIVEN this change is fully implemented
- WHEN the application's scheduled tasks are inspected
- THEN the digest command SHALL NOT appear among them

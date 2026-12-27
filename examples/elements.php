<?php

declare(strict_types=1);

// Logs the user alice in to Permit Elements, and asks for a role as her. She is in the tenant
// engineering. Take both from the session that your application authenticated. The Elements
// configuration document-access is an approval flow in which the role editor has level 3. All
// calls but the login are early access. Set PERMIT_API_KEY to a key of the environment.

use Permit\Model\AccessRequestCreateDetails;
use Permit\Model\AccessRequestUserCreate;
use Permit\Permit;

require __DIR__ . '/../vendor/autoload.php';

$permit = new Permit();
$elements = $permit->elements();

$login = $elements->loginAs('alice', 'engineering');
// A login that Permit refuses does not throw.
if ($login->error !== null || $login->elementsToken === null) {
    throw new RuntimeException("The login failed: {$login->error}");
}

// The URL logs alice in, so send it only to her browser.
$url = $login->redirectUrl->reveal();
echo 'Redirect alice: ', str_starts_with($url, 'https://') ? 'yes' : 'no', "\n";

// The other calls act as alice, because they send her token in place of the API key.
$token = $login->elementsToken->reveal();
$asked = $elements->createAccessRequest('document-access', $token, new AccessRequestUserCreate(
    new AccessRequestCreateDetails('engineering', 'editor'),
    reason: 'I write the next report',
));
echo "The request of alice is {$asked->status}\n";

$canceled = $elements->cancelAccessRequest('document-access', $token, $asked->id);
echo "Now it is {$canceled->status}\n";

// Output:
// Redirect alice: yes
// The request of alice is pending
// Now it is canceled

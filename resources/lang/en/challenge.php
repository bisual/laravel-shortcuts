<?php

declare(strict_types=1);

return [
    'errors' => [
        'challenge_required' => 'This action needs an extra verification.',
        'challenge_invalid' => 'The verification is not valid. Verify again.',
        'challenge_expired' => 'The verification has expired. Verify again.',
        'type_not_available' => 'This verification method is not available for your account.',
        'captcha' => 'The captcha could not be verified.',
        'not_pending' => 'This verification is no longer active. Start a new one.',
        'pending_expired' => 'The verification has expired. Start a new one.',
        'too_many_attempts' => 'Too many failed attempts. Start a new verification.',
        'wrong_password' => 'The password is not correct. Attempts left: :attempts_left.',
        'wrong_code' => 'The code is not correct. Attempts left: :attempts_left.',
    ],
    'otp_mail' => [
        'subject' => 'Your verification code: :code',
        'intro' => 'Use this code to confirm the action you are doing:',
        'expires' => 'The code expires in :minutes minutes.',
        'ignore' => 'If you did not request it, ignore this e-mail and change your password.',
    ],
];

<?php

namespace App\Support;

/**
 * Email providers the dashboard knows the SMTP details for (Contact > Email provider).
 * Picking one fills in the server, port and security; the help says where to find the login.
 * All of them are plain SMTP, so no extra packages are needed.
 */
class MailProviders
{
    /** Setting key: which one was picked, so the page shows the same choice next time. */
    public const SETTING = 'mail_provider';

    public const ALL = [
        'gmail' => [
            'label' => 'Gmail or Google Workspace',
            'host' => 'smtp.gmail.com', 'port' => 587, 'scheme' => 'smtp',
            'username' => 'Your full Gmail or Google Workspace address',
            'password' => 'An app password (16 letters), not your normal password',
            'help' => 'Turn on 2-Step Verification for the account, then make an app password in your Google Account under Security › App passwords. The From address must be this account or one of its aliases.',
            'link' => 'https://myaccount.google.com/apppasswords',
        ],
        'microsoft' => [
            'label' => 'Microsoft 365 or Outlook',
            'host' => 'smtp.office365.com', 'port' => 587, 'scheme' => 'smtp',
            'username' => 'The mailbox’s full email address',
            'password' => 'The mailbox password',
            'help' => 'Your Microsoft 365 admin must turn on Authenticated SMTP for this mailbox (Microsoft 365 admin centre › Users › Active users › Mail › Manage email apps). The From address must be this mailbox. Microsoft is phasing out password sign-in for SMTP, so if the check email fails with a login error, use a sending service such as Brevo instead.',
            'link' => 'https://admin.microsoft.com',
        ],
        'zoho' => [
            'label' => 'Zoho Mail',
            'host' => 'smtp.zoho.com.au', 'port' => 465, 'scheme' => 'smtps',
            'username' => 'Your full Zoho Mail address',
            'password' => 'An app-specific password from your Zoho account’s security settings',
            'help' => 'Accounts in Zoho’s Australian data centre use smtp.zoho.com.au. If you sign in at zoho.com instead, change the server to smtp.zoho.com.',
            'link' => 'https://accounts.zoho.com.au',
        ],
        'brevo' => [
            'label' => 'Brevo',
            'host' => 'smtp-relay.brevo.com', 'port' => 587, 'scheme' => 'smtp',
            'username' => 'Your SMTP login, shown in Brevo under SMTP & API',
            'password' => 'An SMTP key made on the same page',
            'help' => 'Add and verify your domain in Brevo first (Senders, domains and dedicated IPs), so your emails aren’t marked as spam.',
            'link' => 'https://app.brevo.com/settings/keys/smtp',
        ],
        'sendgrid' => [
            'label' => 'SendGrid',
            'host' => 'smtp.sendgrid.net', 'port' => 587, 'scheme' => 'smtp',
            'username_value' => 'apikey',
            'username' => 'Always the word apikey',
            'password' => 'A SendGrid API key with Mail Send access',
            'help' => 'Verify your sender address or domain in SendGrid (Settings › Sender Authentication) before sending.',
            'link' => 'https://app.sendgrid.com/settings/api_keys',
        ],
        'mailgun' => [
            'label' => 'Mailgun',
            'host' => 'smtp.mailgun.org', 'port' => 587, 'scheme' => 'smtp',
            'username' => 'The SMTP login from your domain’s settings in Mailgun',
            'password' => 'That login’s SMTP password',
            'help' => 'If your domain is in Mailgun’s EU region, change the server to smtp.eu.mailgun.org.',
            'link' => 'https://app.mailgun.com',
        ],
        'ses' => [
            'label' => 'Amazon SES (Sydney region)',
            'host' => 'email-smtp.ap-southeast-2.amazonaws.com', 'port' => 587, 'scheme' => 'smtp',
            'username' => 'The SMTP username made in SES under SMTP settings',
            'password' => 'The SMTP password that came with it',
            'help' => 'These are SMTP credentials made in SES, not your AWS access keys. A new SES account only sends to verified addresses until AWS gives it production access.',
            'link' => 'https://ap-southeast-2.console.aws.amazon.com/ses/home?region=ap-southeast-2#/smtp',
        ],
        'postmark' => [
            'label' => 'Postmark',
            'host' => 'smtp.postmarkapp.com', 'port' => 587, 'scheme' => 'smtp',
            'username' => 'Your server’s API token',
            'password' => 'The same server API token',
            'help' => 'Find the token in Postmark under your server › API Tokens. The From address must be a verified sender signature.',
            'link' => 'https://account.postmarkapp.com/servers',
        ],
        'hosting' => [
            'label' => 'My web hosting (cPanel and similar)',
            'host' => '', 'port' => 465, 'scheme' => 'smtps',
            'host_placeholder' => 'mail.yourdomain.com.au',
            'username' => 'The full email address you made in your hosting',
            'password' => 'That mailbox’s password',
            'help' => 'In cPanel, open Email Accounts › Connect Devices for this mailbox to see its outgoing server and port.',
        ],
        'other' => [
            'label' => 'Another SMTP service',
            'host' => '', 'port' => 587, 'scheme' => 'smtp',
            'username' => 'From your provider',
            'password' => 'From your provider',
            'help' => 'Your provider’s help pages list its SMTP server, port and login.',
        ],
    ];

    /** The provider in use: the one picked, else whichever preset has the saved server. */
    public static function current(?string $saved, ?string $mailer, ?string $host): string
    {
        if ($saved === 'log' || ($saved === null && $mailer === 'log')) {
            return 'log';
        }
        if ($saved !== null && isset(self::ALL[$saved])) {
            return $saved;
        }
        foreach (self::ALL as $key => $provider) {
            if ($provider['host'] !== '' && $provider['host'] === $host) {
                return $key;
            }
        }

        return $mailer === 'smtp' ? 'other' : '';
    }
}

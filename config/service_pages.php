<?php

/*
|--------------------------------------------------------------------------
| Public service pages (/services/{slug})
|--------------------------------------------------------------------------
| Owner-confirmed services only. No prices, turnaround promises or claims of
| government affiliation. Address, hours and phone come from Settings.
*/
return [
    'printing-xerox' => [
        'name' => 'Printing & Xerox',
        'heading' => 'Printing and Xerox near Khadavli station',
        'title' => 'Printing & Xerox in Khadavli',
        'description' => 'Black & white and colour printing, Xerox, scanning, photo printing, lamination and binding near Khadavli Railway Station.',
        'intro' => 'Print a file from your phone or email, copy a document, scan it, laminate it or have a project bound — in one visit.',
        'offers' => [
            'Black & white and colour printing',
            'Xerox (photocopy)',
            'Scanning to a digital file',
            'Photo printing',
            'Lamination',
            'Spiral binding and hard binding',
        ],
        'bring' => [
            'The file on your phone or in your email. A PDF keeps its layout best.',
            'The paper size, number of copies, and whether you want colour or black & white.',
            'For binding, all pages in the right order.',
        ],
        'faqs' => [
            ['Can I print from my phone?', 'Yes. Bring the file on your phone or in your email and tell us how you want it printed.'],
            ['How much does it cost?', 'It depends on paper size, colour and number of pages. Ask for the price before we print.'],
        ],
    ],
    'passport-size-photos' => [
        'name' => 'Passport-size photos',
        'heading' => 'Passport-size photos in Khadavli',
        'title' => 'Passport Size Photos in Khadavli',
        'description' => 'Passport-size photos for forms, admissions and applications near Khadavli Railway Station. Check the size and background your form asks for.',
        'intro' => 'Photos for application forms, admissions, exams and identity documents.',
        'offers' => [
            'Passport-size photo prints, in sets of at least 8 copies',
            'Help with the photo for an online form',
        ],
        'bring' => [
            'The form or website instructions that give the photo size and background colour.',
            'The number of copies you need.',
            'For an online form, the file size and format it accepts.',
        ],
        'faqs' => [
            ['Which photo size do I need?', 'It depends on the form. Check its instructions, or bring them and we will read them with you.'],
            ['What is the smallest number of copies?', 'A set has at least 8 copies.'],
        ],
    ],
    'online-forms' => [
        'name' => 'Online forms & applications',
        'heading' => 'Online form filling in Khadavli',
        'title' => 'Online Form Filling in Khadavli',
        'description' => 'Help with online forms in Khadavli: job, exam and admission applications, certificate applications, typing, scanning and document uploads.',
        'intro' => 'Bring your details and documents. We help you fill in the form, scan and upload what it needs, and print your copy.',
        'offers' => [
            'Job and examination applications',
            'Admission and education forms',
            'Help with government certificate applications and online services',
            'Document typing and formatting',
            'Scanning and uploading documents',
        ],
        'bring' => [
            'The name or link of the form, and its last date.',
            'The original documents the form asks for.',
            'Your own mobile phone, for any OTP. Enter it yourself and do not share it.',
        ],
        'faqs' => [
            ['Are you a government office?', 'No. We are a private shop that helps you apply. The department concerned decides every application.'],
            ['When should I come?', 'As early as you can. Websites are often slow near the last date.'],
        ],
    ],
    'money-transfer-recharge-bill-payment' => [
        'name' => 'Money transfer, recharge & bills',
        'heading' => 'Money transfer, recharge and bill payment in Khadavli',
        'title' => 'Money Transfer, Recharge & Bill Payment in Khadavli',
        'description' => 'Money transfer, mobile recharge and bill payment help near Khadavli Railway Station. Check the details and charge before you pay.',
        'intro' => 'Send money, recharge a mobile or pay a bill at the counter, with someone to check the details with you.',
        'offers' => [
            'Money transfer',
            'Mobile recharge',
            'Bill payment',
        ],
        'bring' => [
            'For a transfer: the account holder’s name, account number and IFSC.',
            'For a recharge: the mobile number and operator.',
            'For a bill: the latest bill or the consumer number.',
        ],
        'faqs' => [
            ['Is there a charge or limit?', 'Ask at the counter before you pay. We will tell you the charge and any limit for that transaction.'],
            ['How do I stay safe?', 'Check the name and number on the screen before you confirm, keep the receipt, and never tell anyone your PIN or OTP — including us.'],
        ],
    ],
];

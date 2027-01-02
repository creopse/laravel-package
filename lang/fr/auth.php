<?php

declare(strict_types=1);

return [
    'confirm_password' => 'Confirmer le mot de passe',
    'email_address' => 'Adresse email',
    'email_already_verified' => 'Email déjà vérifié',
    'email_already_verified_text' => 'Votre adresse email a déjà été vérifiée. Vous pouvez accéder à toutes les fonctionnalités.',
    'email_change' => 'Modification de votre adresse email',
    'email_changed_successfully' => 'L\'adresse email de votre compte a été modifiée avec succès.',
    'email_changed_notice' => 'L\'adresse email de votre compte a été remplacée par :email. Si vous n\'êtes pas à l\'origine de ce changement, contactez immédiatement l\'administrateur du site.',
    'email_verification' => 'Vérification d\'email',
    'email_verified_successfully' => 'Email vérifié avec succès',
    'email_verified_successfully_text' => 'Votre adresse email a été vérifiée avec succès. Vous pouvez maintenant accéder à toutes les fonctionnalités.',
    'authenticator_added' => [
        'subject' => 'Une application de codes protège votre compte :name',
        'intro' => 'La connexion à votre compte sur :name demande maintenant un code de votre application, en plus du mot de passe.',
        'warning' => 'Si ce n\'est pas vous, prévenez immédiatement l\'administrateur du site.',
    ],
    'authenticator_removed' => [
        'subject' => 'L\'application de codes a été retirée de votre compte :name',
        'intro' => 'La connexion à votre compte sur :name ne demande plus de code de votre application.',
        'warning' => 'Si ce n\'est pas vous, changez votre mot de passe et prévenez l\'administrateur du site.',
    ],
    'authenticator_recovery_used' => [
        'subject' => 'Un code de secours a servi pour votre compte :name',
        'intro' => 'Quelqu\'un s\'est connecté à votre compte sur :name avec un code de secours. Codes restants : :left.',
        'warning' => 'Si ce n\'est pas vous, changez votre mot de passe et vos codes de secours.',
    ],
    'back_to_site' => 'Retour au site',
    'email_not_verified' => 'Email non vérifié',
    'email_not_verified_text' => 'Ce lien n\'est plus celui de votre adresse. Demandez-en un nouveau depuis votre compte.',
    'failed' => 'Ces identifiants ne correspondent pas à nos enregistrements.',
    'login_code' => [
        'subject' => 'Votre code de connexion à :name',
        'intro' => 'Voici le code pour vous connecter à :name :',
        'validity' => 'Il est valable :minutes minutes et ne sert qu\'une fois.',
        'warning' => 'Si vous n\'essayez pas de vous connecter, quelqu\'un connaît votre mot de passe : changez-le, et ne donnez ce code à personne.',
    ],
    'new_password' => 'Nouveau mot de passe',
    'passkey_added' => [
        'subject' => 'Une clé d\'accès a été ajoutée à votre compte :name',
        'intro' => 'La clé d\'accès « :passkey » permet maintenant de se connecter à votre compte sur :name, sans mot de passe.',
        'warning' => 'Si ce n\'est pas vous, supprimez-la dans les informations de votre compte et changez votre mot de passe.',
    ],
    'password' => 'Le mot de passe est incorrect',
    'password_reset' => 'Réinitialisation du mot de passe',
    'password_reset_done' => 'Votre mot de passe est modifié. Vous pouvez vous connecter.',
    'reset_password' => 'Réinitialiser le mot de passe',
    'throttle' => 'Tentatives de connexion trop nombreuses. Veuillez essayer de nouveau dans :seconds secondes.',
];

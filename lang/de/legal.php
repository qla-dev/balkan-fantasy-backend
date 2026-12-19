<?php

return [
    'back' => 'Zurück zur Anmeldung',
    'links' => ['privacy' => 'Datenschutz', 'terms' => 'Bedingungen', 'cookies' => 'Cookies'],
    'privacy' => [
        'title' => 'Datenschutzerklärung',
        'sections' => [
            'Werbung' => 'Wenn Werbung aktiviert ist, verwenden die Spielseiten auf Kroatisch, Englisch und Deutsch Google AdSense im Web und Google AdMob in der App. Google und seine Partner können IP-Adressen, Gerätekennungen und Anzeigenaufrufe verarbeiten.',
            'Anmeldung' => 'Apple oder Google bestätigt deine Identität. Balkan Fantasy prüft den signierten Nachweis und speichert den Anbieter, eine pseudonymisierte Profilkennung und den gegebenenfalls im Nachweis enthaltenen Namen in deiner Sitzung. Wenn der Anbieter deinen Namen übermittelt, tragen wir ihn als Managernamen ein. Du kannst ihn ändern. Dein Passwort gibst du nur bei Apple oder Google ein.',
            'Profil und Team' => 'Dein Managername und deine Einstellungen bleiben auf dem Gerät. Nach der Einrichtung speichert der Server Teamname, Wappen, gewähltes Land, Aufstellungen und Ligamitgliedschaften unter deiner Kontokennung, um Punkte und Platzierungen zu berechnen. Andere Manager sehen den Teamnamen, das Wappen, die optionale Landesflagge und die Punkte. Mitglieder sehen den Code ihrer privaten Liga. Jeder mit dem Code kann beitreten.',
            'Live-Ergebnisse' => 'Für Live-Ergebnisse verbindet sich die App mit einem Server bei Northflank. Wenn du ein Spiel öffnest, sendet die App die Spielkennung, um Statistiken und Spielereignisse zu erhalten.',
            'Deine Einstellungen' => 'Du kannst dein Profil bearbeiten oder die Einrichtung deines Teams neu starten. Wenn du die App- oder Websitedaten auf dem Gerät löschst, entfernst du auch lokal gespeicherte Teams.',
            'Profil löschen' => 'Wähle in den Einstellungen „Profil löschen“ und bestätige die Löschung. Wir löschen dein Profil auf diesem Gerät und auf dem Server sowie deine Aufstellungen und Ligamitgliedschaften. Deine Ligen übernimmt das Mitglied, das jeweils am längsten dabei ist. Ligen ohne weitere Mitglieder werden gelöscht.',
        ],
    ],
    'terms' => [
        'title' => 'Nutzungsbedingungen',
        'sections' => [
            'Das Spiel' => 'Bei Balkan Fantasy stellst du ein Team aus fünf Ligen zusammen und verfolgst die Leistungen deiner Spieler. Ergebnisse kannst du ohne Anmeldung ansehen. Um dein Team zu verwalten, melde dich mit Apple oder Google an.',
            'Dein Konto' => 'Nutze dein eigenes Konto und melde dich auf gemeinsam genutzten Geräten nach dem Spiel ab. Verwende für Manager- und Teamnamen keine Beleidigungen oder persönlichen Daten anderer Personen.',
            'Ergebnisse und Punkte' => 'Spielplan, Aufstellungen und Ergebnisse hängen von den übermittelten Spieldaten ab. Live-Daten können verspätet eintreffen. Korrekturen können den Punktestand ändern.',
            'Dein Fortschritt' => 'Die Anmeldung auf einem anderen Gerät überträgt dein Team nicht. Wenn du die Website- oder App-Daten löschst, kann dein Fortschritt verloren gehen.',
        ],
    ],
    'cookies' => [
        'title' => 'Cookies',
        'sections' => [
            'Werbung' => 'Google und seine Partner können Cookies verwenden, um Anzeigen auszuliefern, deren Reichweite zu messen, Betrug zu verhindern und mit deiner Einwilligung Werbung im Web zu personalisieren.',
            'Anmeldung und Sicherheit' => 'Das Cookie :session verbindet deinen Browser mit deiner Sitzung. XSRF-TOKEN schützt vor Anfragen, die andere Websites in deinem Namen senden könnten. Beide Cookies laufen nach :minutes Minuten Inaktivität ab.',
            'Auf dem Smartphone angemeldet bleiben' => 'Die Apps für iOS und Android verwenden das geschützte Cookie bf_device, um deine Anmeldung wiederherzustellen. Der Server speichert einen Hash des Gerätetokens, deine Kontokennung, den Anbieter und das Ablaufdatum. Das Cookie ist bis zu 365 Tage gültig und wird bei Nutzung der App erneuert. Wenn du dich abmeldest, endet der Zugriff auf diesem Gerät. Wenn du dein Profil löschst, werden alle gespeicherten Geräteanmeldungen widerrufen.',
            'Anmeldung über andere Dienste' => 'Wenn du das Anmeldefenster öffnest, können Apple oder Google auf ihren Websites eigene Cookies verwenden.',
            'Deine Daten verwalten' => 'Du kannst Cookies in den Browsereinstellungen löschen oder blockieren. Ohne Cookies funktioniert die Anmeldung möglicherweise nicht. Dein Kader wird separat im Browser gespeichert. Das Löschen der Websitedaten entfernt die lokale Kopie des Kaders. Ligamitgliedschaften und frühere Aufstellungen bleiben auf dem Server.',
        ],
    ],
];

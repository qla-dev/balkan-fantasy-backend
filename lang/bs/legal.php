<?php

return [
    'back' => 'Nazad na prijavu',
    'links' => ['privacy' => 'Privatnost', 'terms' => 'Uslovi korištenja', 'cookies' => 'Kolačići'],
    'privacy' => [
        'title' => 'Politika privatnosti',
        'sections' => [
            'Oglasi' => 'Ako odabereš bosanski, utakmice i njihove detalje prikazujemo na hrvatskom. Na ekranima utakmica na hrvatskom, engleskom i njemačkom koristimo Google AdSense na webu i Google AdMob u mobilnoj aplikaciji kada su oglasi omogućeni. Google i njegovi partneri mogu obrađivati IP adresu, identifikatore uređaja i podatke o prikazima oglasa.',
            'Prijava' => 'Apple ili Google potvrđuje tvoj identitet. Balkan Fantasy provjerava potpis servisa i u sesiji pamti način prijave, oznaku profila izvedenu iz identifikatora računa i ime ako je dio potpisane potvrde. Ako servis pošalje tvoje ime, njime popunjavamo polje za ime menadžera. Možeš ga promijeniti. Lozinku unosiš samo kod Applea ili Googlea.',
            'Profil i ekipa' => 'Ime menadžera i postavke čuvaju se na uređaju. Kada završiš podešavanje, server uz oznaku računa čuva naziv i grb tima, odabranu državu, sastave i članstva u ligama radi bodovanja i poretka. Drugi menadžeri na rang-listama vide naziv i grb tima, zastavu ako odabereš državu i bodove. Kod privatne lige vide njeni članovi. Svako ko dobije kod može se pridružiti.',
            'Rezultati uživo' => 'Za prikaz rezultata aplikacija se povezuje sa serverom na Northflanku. Kada otvoriš utakmicu, aplikacija šalje njen broj kako bi primala statistiku i događaje s terena.',
            'Tvoje postavke' => 'U postavkama možeš promijeniti profil ili ponovo pokrenuti podešavanje ekipe. Brisanjem podataka aplikacije ili stranice na uređaju uklanjaš i lokalne podatke o ekipama.',
            'Brisanje profila' => 'U Postavkama odaberi „Obriši profil“ i potvrdi brisanje. Brišemo tvoj profil s ovog uređaja i servera, sastave i članstva u ligama. Tvoje lige preuzima član koji je najduže u ligi. Ako nema drugih članova, liga se briše.',
        ],
    ],
    'terms' => [
        'title' => 'Uslovi korištenja',
        'sections' => [
            'Igra' => 'Balkan Fantasy ti omogućava da sastaviš ekipu od igrača iz pet liga i pratiš njihove nastupe. Rezultate možeš pregledati bez prijave. Za upravljanje ekipom prijavi se putem Applea ili Googlea.',
            'Korištenje računa' => 'Koristi svoj račun i odjavi se nakon igre na zajedničkom uređaju. Za ime menadžera i ekipe nemoj koristiti uvredljive nazive ili tuđe lične podatke.',
            'Rezultati i bodovi' => 'Raspored, sastavi i rezultati zavise od podataka koje dobijamo s utakmica. Podaci uživo mogu kasniti, a naknadne ispravke mogu promijeniti bodove.',
            'Čuvanje napretka' => 'Prijava na drugom uređaju ne prenosi ekipu. Ako obrišeš podatke stranice ili aplikacije, možeš izgubiti svoj napredak.',
        ],
    ],
    'cookies' => [
        'title' => 'Kolačići',
        'sections' => [
            'Oglasi' => 'Google i njegovi partneri mogu koristiti kolačiće za prikaz i mjerenje oglasa, sprečavanje zloupotrebe i, uz tvoju saglasnost, personalizaciju oglasa na webu.',
            'Prijava i sigurnost' => 'Kolačić :session povezuje preglednik s tvojom sesijom. XSRF-TOKEN služi za zaštitu od zahtjeva koje druge stranice mogu pokušati poslati u tvoje ime. Oba kolačića ističu nakon :minutes minuta neaktivnosti.',
            'Prijava na telefonu' => 'Aplikacije za iOS i Android koriste zaštićeni kolačić bf_device za obnovu prijave. Server čuva sažetak tokena uređaja, oznaku računa, način prijave i datum isteka. Kolačić vrijedi do 365 dana i obnavlja se korištenjem aplikacije. Odjava prekida pristup na tom uređaju. Brisanje profila poništava prijave na svim zapamćenim uređajima.',
            'Prijava putem drugih servisa' => 'Kad otvoriš prozor za prijavu, Apple ili Google mogu koristiti vlastite kolačiće na svojoj stranici.',
            'Upravljanje podacima' => 'U postavkama preglednika možeš obrisati ili blokirati kolačiće. Bez njih prijava možda neće raditi. Sastav ekipe se čuva odvojeno u lokalnoj memoriji preglednika. Brisanje svih podataka stranice uklanja lokalnu kopiju sastava. Članstva u ligama i ranije prijavljeni sastavi ostaju na serveru.',
        ],
    ],
];

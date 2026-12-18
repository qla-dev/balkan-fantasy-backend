<?php

return [
    'back' => 'Nazad na prijavu',
    'links' => ['privacy' => 'Privatnost', 'terms' => 'Uslovi korištenja', 'cookies' => 'Kolačići'],
    'privacy' => [
        'title' => 'Politika privatnosti',
        'sections' => [
            'Prijava' => 'Kad odabereš Apple ili Google, taj servis potvrđuje tvoj identitet. Balkan Fantasy provjerava potpis servisa i u sesiji pamti način prijave i oznaku profila izvedenu iz identifikatora računa. Lozinku unosiš samo kod Applea ili Googlea.',
            'Profil i ekipa' => 'Ime menadžera, naziv ekipe, sastav i postavke ostaju u aplikaciji ili pregledniku na ovom uređaju. Odjava prekida sesiju, ali zadržava ove podatke. Na drugom uređaju neće se automatski pojaviti.',
            'Rezultati uživo' => 'Za prikaz rezultata aplikacija se povezuje sa serverom na Northflanku. Kada otvoriš utakmicu, aplikacija šalje njen broj kako bi primala statistiku i događaje s terena.',
            'Tvoje postavke' => 'U postavkama možeš promijeniti profil ili ponovo pokrenuti podešavanje ekipe. Brisanjem podataka aplikacije ili stranice na uređaju uklanjaš i lokalne podatke o ekipama.',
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
            'Prijava i sigurnost' => 'Kolačić :session povezuje preglednik s tvojom sesijom. XSRF-TOKEN služi za zaštitu od zahtjeva koje druge stranice mogu pokušati poslati u tvoje ime. Oba kolačića ističu nakon :minutes minuta neaktivnosti.',
            'Prijava putem drugih servisa' => 'Kad otvoriš prozor za prijavu, Apple ili Google mogu koristiti vlastite kolačiće na svojoj stranici.',
            'Upravljanje podacima' => 'U postavkama preglednika možeš obrisati ili blokirati kolačiće. Bez njih prijava možda neće raditi. Sastav ekipe se čuva odvojeno u lokalnoj memoriji preglednika. Brisanje svih podataka stranice uklanja i sastav.',
        ],
    ],
];

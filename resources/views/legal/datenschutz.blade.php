@extends('_layouts.base')

@section('body')
    <body>
        <div class="card">
            <div class="body">
                <h1>Datenschutzerklärung</h1>

                <h2>Einleitung</h2>

                <p>Mit der folgenden Datenschutzerklärung möchten wir Sie darüber aufklären, welche Arten Ihrer
                    personenbezogenen Daten (nachfolgend auch kurz als "Daten“ bezeichnet) wir zu welchen Zwecken und in
                    welchem Umfang im Rahmen der Bereitstellung unserer Applikation verarbeiten.</p>

                <p>Die verwendeten Begriffe sind nicht geschlechtsspezifisch.</p>

                <p>Stand: 1. Januar 2027</p>
                <h2>Inhaltsübersicht</h2>
                <ul class="index">
                    <li><a class="index-link" href="#m1870">Einleitung</a></li>
                    <li><a class="index-link" href="#m3">Verantwortlicher</a></li>
                    <li><a class="index-link" href="#mOverview">Übersicht der Verarbeitungen</a></li>
                    <li><a class="index-link" href="#m13">Maßgebliche Rechtsgrundlagen</a></li>
                    <li><a class="index-link" href="#m27">Sicherheitsmaßnahmen</a></li>
                    <li><a class="index-link" href="#m12">Löschung von Daten</a></li>
                    <li><a class="index-link" href="#profilbilder">Profilbilder</a></li>
                    <li><a class="index-link" href="#aenderungsprotokoll">Änderungsprotokoll</a></li>
                    @if(config('mcp.enabled'))<li><a class="index-link" href="#ki-assistent">KI-Assistenten der Administratoren</a></li>@endif

                    <li><a class="index-link" href="#m134">Einsatz von Cookies</a></li>
                    <li><a class="index-link" href="#m225">Bereitstellung des Onlineangebotes und Webhosting</a></li>
                    <li><a class="index-link" href="#m17">Newsletter und elektronische Benachrichtigungen</a></li>
                    <li><a class="index-link" href="#m328">Plugins und eingebettete Funktionen sowie Inhalte</a></li>
                    <li><a class="index-link" href="#rechte">Ihre Rechte</a></li>
                </ul>
                <h2 id="m3">Verantwortlicher</h2>


                <p>{{env('impressum.name')}}
                    <br />{{env('impressum.street')}} {{env('impressum.number')}}
                    <br />{{env('impressum.zip')}} {{env('impressum.city')}}</p>

                <p>E-Mail-Adresse: <a href="mailto:{{ env('impressum.mail') }}">{{ env('impressum.mail') }}</a>.</p>

                <p>Telefon: {{env('impressum.phone')}}</p>

                <p>Impressum: <a href="{{ route('legal.impressum') }}" target="_blank">{{ route('legal.impressum') }}</a>.
                </p>

                <h2 id="mOverview">Übersicht der Verarbeitungen</h2>
                <p>Die nachfolgende Übersicht fasst die Arten der verarbeiteten Daten und die Zwecke ihrer Verarbeitung
                    zusammen und verweist auf die betroffenen Personen.</p>
                <h3>Arten der verarbeiteten Daten</h3>

                <ul>
                    <li>Bestandsdaten (z.B. Namen, Adressen).</li>
                    <li>Bilddaten (freiwillige Profilbilder).</li>
                    <li>Inhaltsdaten (z.B. Eingaben in Onlineformularen).</li>
                    <li>Kontaktdaten (z.B. E-Mail, Telefonnummern).</li>
                    <li>Meta-/Kommunikationsdaten (z.B. Geräte-Informationen, IP-Adressen).</li>
                    <li>Nutzungsdaten (z.B. besuchte Webseiten, Interesse an Inhalten, Zugriffszeiten).</li>
                    <li>Protokolldaten (Änderungen an Benutzerkonten, Rechten, Qualifikationen und Status).</li>
                </ul>
                <h3>Kategorien betroffener Personen</h3>
                <ul>
                    <li>Kommunikationspartner.</li>
                    <li>Nutzer (z.B. Webseitenbesucher, Nutzer von Onlinediensten).</li>
                </ul>
                <h3>Zwecke der Verarbeitung</h3>
                <ul>
                    <li>Anmeldeverfahren.</li>
                    <li>Bereitstellung unseres Onlineangebotes und Nutzerfreundlichkeit.</li>
                    <li>Direktmarketing (z.B. per E-Mail oder postalisch).</li>
                    <li>Gegenseitiges Erkennen der Mitglieder im Dienst.</li>
                    <li>Kontaktanfragen und Kommunikation.</li>
                    <li>Nachvollziehbarkeit von Änderungen.</li>
                    <li>Erbringung vertraglicher Leistungen und Kundenservice.</li>
                </ul>
                <h3 id="m13">Maßgebliche Rechtsgrundlagen</h3>
                <p>Im Folgenden erhalten Sie eine Übersicht der Rechtsgrundlagen der DSGVO, auf deren Basis wir
                    personenbezogene Daten verarbeiten. Bitte nehmen Sie zur Kenntnis, dass neben den Regelungen der
                    DSGVO nationale Datenschutzvorgaben in Ihrem bzw. unserem Wohn- oder Sitzland gelten können. Sollten
                    ferner im Einzelfall speziellere Rechtsgrundlagen maßgeblich sein, teilen wir Ihnen diese in der
                    Datenschutzerklärung mit.</p>

                <ul>
                    <li><strong>Einwilligung (Art. 6 Abs. 1 S. 1 lit. a. DSGVO)</strong> - Die betroffene Person hat
                        ihre Einwilligung in die Verarbeitung der sie betreffenden personenbezogenen Daten für einen
                        spezifischen Zweck oder mehrere bestimmte Zwecke gegeben.
                    </li>
                    <li><strong>Vertragserfüllung und vorvertragliche Anfragen (Art. 6 Abs. 1 S. 1 lit. b.
                            DSGVO)</strong> - Die Verarbeitung ist für die Erfüllung eines Vertrags, dessen
                        Vertragspartei die betroffene Person ist, oder zur Durchführung vorvertraglicher Maßnahmen
                        erforderlich, die auf Anfrage der betroffenen Person erfolgen.
                    </li>
                    <li><strong>Berechtigte Interessen (Art. 6 Abs. 1 S. 1 lit. f. DSGVO)</strong> - Die Verarbeitung
                        ist zur Wahrung der berechtigten Interessen des Verantwortlichen oder eines Dritten
                        erforderlich, sofern nicht die Interessen oder Grundrechte und Grundfreiheiten der betroffenen
                        Person, die den Schutz personenbezogener Daten erfordern, überwiegen.
                    </li>
                </ul>
                <p><strong>Nationale Datenschutzregelungen in Deutschland</strong>: Zusätzlich zu den
                    Datenschutzregelungen der Datenschutz-Grundverordnung gelten nationale Regelungen zum Datenschutz in
                    Deutschland. Hierzu gehört insbesondere das Gesetz zum Schutz vor Missbrauch personenbezogener Daten
                    bei der Datenverarbeitung (Bundesdatenschutzgesetz – BDSG). Das BDSG enthält insbesondere
                    Spezialregelungen zum Recht auf Auskunft, zum Recht auf Löschung, zum Widerspruchsrecht, zur
                    Verarbeitung besonderer Kategorien personenbezogener Daten, zur Verarbeitung für andere Zwecke und
                    zur Übermittlung sowie automatisierten Entscheidungsfindung im Einzelfall einschließlich Profiling.
                    Des Weiteren regelt es die Datenverarbeitung für Zwecke des Beschäftigungsverhältnisses (§ 26 BDSG),
                    insbesondere im Hinblick auf die Begründung, Durchführung oder Beendigung von
                    Beschäftigungsverhältnissen sowie die Einwilligung von Beschäftigten. Ferner können
                    Landesdatenschutzgesetze der einzelnen Bundesländer zur Anwendung gelangen.</p>

                <h2 id="m27">Sicherheitsmaßnahmen</h2>
                <p>Wir treffen nach Maßgabe der gesetzlichen Vorgaben unter Berücksichtigung des Stands der Technik, der
                    Implementierungskosten und der Art, des Umfangs, der Umstände und der Zwecke der Verarbeitung sowie
                    der unterschiedlichen Eintrittswahrscheinlichkeiten und des Ausmaßes der Bedrohung der Rechte und
                    Freiheiten natürlicher Personen geeignete technische und organisatorische Maßnahmen, um ein dem
                    Risiko angemessenes Schutzniveau zu gewährleisten.</p>

                <p>Zu den Maßnahmen gehören insbesondere die Sicherung der Vertraulichkeit, Integrität und Verfügbarkeit
                    von Daten durch Kontrolle des physischen und elektronischen Zugangs zu den Daten als auch des sie
                    betreffenden Zugriffs, der Eingabe, der Weitergabe, der Sicherung der Verfügbarkeit und ihrer
                    Trennung. Des Weiteren haben wir Verfahren eingerichtet, die eine Wahrnehmung von
                    Betroffenenrechten, die Löschung von Daten und Reaktionen auf die Gefährdung der Daten
                    gewährleisten. Ferner berücksichtigen wir den Schutz personenbezogener Daten bereits bei der
                    Entwicklung bzw. Auswahl von Hardware, Software sowie Verfahren entsprechend dem Prinzip des
                    Datenschutzes, durch Technikgestaltung und durch datenschutzfreundliche Voreinstellungen.</p>

                <p><strong>SSL-Verschlüsselung (https)</strong>: Um Ihre via unserem Online-Angebot übermittelten Daten
                    zu schützen, nutzen wir eine SSL-Verschlüsselung. Sie erkennen derart verschlüsselte Verbindungen an
                    dem Präfix https:// in der Adresszeile Ihres Browsers.</p>

                <h2 id="m12">Löschung von Daten</h2>
                <p>Die von uns verarbeiteten Daten werden nach Maßgabe der gesetzlichen Vorgaben gelöscht, sobald deren
                    zur Verarbeitung erlaubten Einwilligungen widerrufen werden oder sonstige Erlaubnisse entfallen
                    (z.B. wenn der Zweck der Verarbeitung dieser Daten entfallen ist oder sie für den Zweck nicht
                    erforderlich sind).</p>

                <p>Sofern die Daten nicht gelöscht werden, weil sie für andere und gesetzlich zulässige Zwecke
                    erforderlich sind, wird deren Verarbeitung auf diese Zwecke beschränkt. D.h., die Daten werden
                    gesperrt und nicht für andere Zwecke verarbeitet. Das gilt z.B. für Daten, die aus handels- oder
                    steuerrechtlichen Gründen aufbewahrt werden müssen oder deren Speicherung zur Geltendmachung,
                    Ausübung oder Verteidigung von Rechtsansprüchen oder zum Schutz der Rechte einer anderen natürlichen
                    oder juristischen Person erforderlich ist.</p>

                <p>Unsere Datenschutzhinweise können ferner weitere Angaben zu der Aufbewahrung und Löschung von Daten
                    beinhalten, die für die jeweiligen Verarbeitungen vorrangig gelten.</p>

                <h2 id="profilbilder">Profilbilder</h2>
                <p>Sie können in Ihrem Profil ein Bild von sich hochladen. Das ist freiwillig. Ohne Bild haben Sie keine
                    Nachteile, es werden dann Ihre Initialen angezeigt. Nur Sie selbst können ein Bild für Ihr Konto
                    hochladen.</p>

                <p>Das Bild wird vor dem Hochladen in Ihrem Browser zugeschnitten und verkleinert. Gespeichert wird nur
                    dieses kleine Bild, ohne Zusatzinformationen wie Aufnahmeort oder Aufnahmezeit. Es liegt auf unserem
                    Server und wird nicht zur automatischen Gesichtserkennung verwendet.</p>

                <p>Sehen können das Bild nur angemeldete und freigegebene Mitglieder der Gliederungen, in denen Sie selbst
                    freigegeben sind, sowie die Administratoren des Portals. Administratoren Ihrer Gliederung können ein
                    ungeeignetes Bild löschen.</p>

                <p>Mit dem Hochladen willigen Sie in diese Verarbeitung ein. Sie können die Einwilligung jederzeit für die
                    Zukunft widerrufen, indem Sie das Bild in Ihrem Profil löschen. Die Verarbeitung bis dahin bleibt
                    rechtmäßig.</p>

                <ul class="m-elements">
                    <li><strong>Verarbeitete Datenarten:</strong> Bilddaten (Profilbild).</li>
                    <li><strong>Betroffene Personen:</strong> Nutzer, die ein Profilbild hochladen.</li>
                    <li><strong>Zwecke der Verarbeitung:</strong> Gegenseitiges Erkennen der Mitglieder im Dienst.</li>
                    <li><strong>Speicherdauer:</strong> Bis Sie das Bild löschen oder ersetzen oder bis Ihr Konto gelöscht
                        wird. Im Zwischenspeicher eines Browsers, in dem das Bild schon angezeigt wurde, kann es länger
                        vorhanden sein.
                    </li>
                    <li><strong>Rechtsgrundlagen:</strong> Einwilligung (Art. 6 Abs. 1 S. 1 lit. a. DSGVO).</li>
                </ul>

                <h2 id="aenderungsprotokoll">Änderungsprotokoll</h2>
                <p>Wichtige Änderungen im Portal werden protokolliert, damit nachvollziehbar bleibt, wer was wann geändert
                    hat. Festgehalten werden:</p>

                <ul>
                    <li>Anträge auf Aufnahme in eine Gliederung, Freigaben und das Entfernen aus einer Gliederung,</li>
                    <li>Änderungen an Rechten, zum Beispiel als Administrator,</li>
                    <li>das Zuordnen und Entfernen von Qualifikationen,</li>
                    <li>Änderungen am Einsatzstatus und an der Herkunft eines Helfers sowie abgelehnte Empfehlungen,</li>
                    <li>Änderungen an Benutzerdaten (z.B. Name, E-Mail-Adresse, Handynummer) durch andere Personen und das
                        Löschen eines Kontos. Änderungen an den eigenen Daten werden nicht protokolliert,
                    </li>
                    <li>das Herunterladen der Helferliste.</li>
                </ul>

                <p>Ein Eintrag enthält den Zeitpunkt, die Person, die geändert hat, die betroffene Person, die Art der
                    Änderung, in der Regel den alten und den neuen Wert und gegebenenfalls einen Grund. Passwörter
                    werden nicht protokolliert. Sehen können die Einträge nur die Administratoren der jeweiligen
                    Gliederung und des Portals.</p>

                <ul class="m-elements">
                    <li><strong>Verarbeitete Datenarten:</strong> Bestandsdaten (z.B. Namen), Kontaktdaten (z.B. E-Mail,
                        Telefonnummern), Protokolldaten.
                    </li>
                    <li><strong>Betroffene Personen:</strong> Nutzer.</li>
                    <li><strong>Zwecke der Verarbeitung:</strong> Nachvollziehbarkeit von Änderungen, Aufklärung von Fehlern
                        und Schutz vor Missbrauch von Rechten.
                    </li>
                    <li><strong>Speicherdauer:</strong> Die Einträge werden gespeichert, solange das Konto der betroffenen Person
                        besteht. Ein Jahr nach der Löschung des Kontos werden alle Einträge über diese Person entfernt. In
                        Einträgen über andere Personen, die sie geändert hat, steht statt des Namens nur noch eine Nummer.
                        In Sicherungskopien können die Einträge noch enthalten sein, bis diese gelöscht werden.
                    </li>
                    <li><strong>Rechtsgrundlagen:</strong> Berechtigte Interessen (Art. 6 Abs. 1 S. 1 lit. f. DSGVO). Unser
                        Interesse ist, Änderungen an Rechten, Qualifikationen und Status nachvollziehen zu können. Sie können
                        dieser Verarbeitung aus Gründen, die sich aus Ihrer besonderen Situation ergeben, widersprechen
                        (Art. 21 DSGVO).
                    </li>
                </ul>

                @if(config('mcp.enabled'))
                <h2 id="ki-assistent">KI-Assistenten der Administratoren</h2>
                <p>Administratoren einer Gliederung können einen KI-Assistenten eines anderen Anbieters (z.B. Claude von Anthropic
                    oder ChatGPT von OpenAI) mit dem Portal verbinden, wenn die Funktion für ihre Gliederung eingeschaltet ist. Der
                    Assistent hilft beim Anlegen und Ändern von Diensten, Fortbildungen, News und Terminen. Die Verbindung richtet der
                    Administrator selbst ein und kann sie jederzeit in seinem Profil trennen.</p>
                <p>Der Anbieter des Assistenten erhält den Namen der Gliederung, Qualifikationen und Tags sowie Dienste und
                    Fortbildungen mit Zeiten, Orten, Bemerkungen und Beschreibungen. Ob eine Position frei oder eingeteilt ist, wird
                    übermittelt, aber nicht, wer eingeteilt ist. Beim Anlegen von News und Terminen erhält er außerdem die Anzahl der
                    Mailempfänger und der Termine am selben Tag. Namen, E-Mail-Adressen, Telefonnummern und der Einsatzstatus der
                    Mitglieder werden vom Portal nicht übermittelt. Bemerkungen und Beschreibungen sind freie Texte. Haben
                    Administratoren dort Angaben zu Personen eingetragen, werden sie mit übermittelt.</p>

                <ul class="m-elements">
                    <li><strong>Verarbeitete Datenarten:</strong> Inhaltsdaten (Angaben zu Diensten und Fortbildungen), interne
                        Nummer des Administrators im Zugriffsschlüssel, Protokolldaten (Änderungen stehen im Änderungsprotokoll).
                    </li>
                    <li><strong>Betroffene Personen:</strong> Administratoren, die einen Assistenten verbinden. Andere Personen nur,
                        wenn sie in freien Texten genannt sind.
                    </li>
                    <li><strong>Zwecke der Verarbeitung:</strong> Erleichterung der Dienstplanung.</li>
                    <li><strong>Empfänger:</strong> der Anbieter, den der Administrator auswählt. Er kann seinen Sitz außerhalb der EU
                        haben, zum Beispiel in den USA. Für die Verarbeitung dort gilt seine Datenschutzerklärung.
                    </li>
                    <li><strong>Rechtsgrundlagen:</strong> Berechtigte Interessen (Art. 6 Abs. 1 S. 1 lit. f. DSGVO).</li>
                </ul>
                @endif

                <h2 id="m134">Einsatz von Cookies</h2>
                <p>Cookies sind Textdateien, die Daten von besuchten Websites oder Domains enthalten und von einem
                    Browser auf dem Computer des Benutzers gespeichert werden. Ein Cookie dient in erster Linie dazu,
                    die Informationen über einen Benutzer während oder nach seinem Besuch innerhalb eines
                    Onlineangebotes zu speichern. Zu den gespeicherten Angaben können z.B. die Spracheinstellungen auf
                    einer Webseite, der Loginstatus, ein Warenkorb oder die Stelle, an der ein Video geschaut wurde,
                    gehören. Zu dem Begriff der Cookies zählen wir ferner andere Technologien, die die gleichen
                    Funktionen wie Cookies erfüllen (z.B. wenn Angaben der Nutzer anhand pseudonymer
                    Onlinekennzeichnungen gespeichert werden, auch als "Nutzer-IDs" bezeichnet)</p>

                <p><strong>Die folgenden Cookie-Typen und Funktionen werden unterschieden:</strong></p>
                <ul>
                    <li><strong>Temporäre Cookies (auch: Session- oder Sitzungs-Cookies):</strong>&nbsp;Temporäre
                        Cookies werden spätestens gelöscht, nachdem ein Nutzer ein Online-Angebot verlassen und seinen
                        Browser geschlossen hat.
                    </li>
                    <li><strong>Permanente Cookies:</strong>&nbsp;Permanente Cookies bleiben auch nach dem Schließen des
                        Browsers gespeichert. So kann beispielsweise der Login-Status gespeichert oder bevorzugte
                        Inhalte direkt angezeigt werden, wenn der Nutzer eine Website erneut besucht. Ebenso können die
                        Interessen von Nutzern, die zur Reichweitenmessung oder zu Marketingzwecken verwendet werden, in
                        einem solchen Cookie gespeichert werden.
                    </li>
                    <li><strong>First-Party-Cookies:</strong>&nbsp;First-Party-Cookies werden von uns selbst gesetzt.
                    </li>
                    <li><strong>Third-Party-Cookies (auch: Drittanbieter-Cookies)</strong>: Drittanbieter-Cookies werden
                        hauptsächlich von Werbetreibenden (sog. Dritten) verwendet, um Benutzerinformationen zu
                        verarbeiten.
                    </li>
                    <li><strong>Notwendige (auch: essentielle oder unbedingt erforderliche) Cookies:</strong> Cookies
                        können zum einen für den Betrieb einer Webseite unbedingt erforderlich sein (z.B. um Logins oder
                        andere Nutzereingaben zu speichern oder aus Gründen der Sicherheit).
                    </li>
                    <li><strong>Statistik-, Marketing- und Personalisierungs-Cookies</strong>: Ferner werden Cookies im
                        Regelfall auch im Rahmen der Reichweitenmessung eingesetzt sowie dann, wenn die Interessen eines
                        Nutzers oder sein Verhalten (z.B. Betrachten bestimmter Inhalte, Nutzen von Funktionen etc.) auf
                        einzelnen Webseiten in einem Nutzerprofil gespeichert werden. Solche Profile dienen dazu, den
                        Nutzern z.B. Inhalte anzuzeigen, die ihren potentiellen Interessen entsprechen. Dieses Verfahren
                        wird auch als "Tracking", d.h., Nachverfolgung der potentiellen Interessen der Nutzer
                        bezeichnet. Soweit wir Cookies oder "Tracking"-Technologien einsetzen, informieren wir Sie
                        gesondert in unserer Datenschutzerklärung oder im Rahmen der Einholung einer Einwilligung.
                    </li>
                </ul>
                <p><strong>Hinweise zu Rechtsgrundlagen: </strong> Auf welcher Rechtsgrundlage wir Ihre
                    personenbezogenen Daten mit Hilfe von Cookies verarbeiten, hängt davon ab, ob wir Sie um eine
                    Einwilligung bitten. Falls dies zutrifft und Sie in die Nutzung von Cookies einwilligen, ist die
                    Rechtsgrundlage der Verarbeitung Ihrer Daten die erklärte Einwilligung. Andernfalls werden die
                    mithilfe von Cookies verarbeiteten Daten auf Grundlage unserer berechtigten Interessen (z.B. an
                    einem betriebswirtschaftlichen Betrieb unseres Onlineangebotes und dessen Verbesserung) verarbeitet
                    oder, wenn der Einsatz von Cookies erforderlich ist, um unsere vertraglichen Verpflichtungen zu
                    erfüllen.</p>

                <p><strong>Speicherdauer: </strong>Sofern wir Ihnen keine expliziten Angaben zur Speicherdauer von
                    permanenten Cookies mitteilen (z. B. im Rahmen eines sog. Cookie-Opt-Ins), gehen Sie bitte davon
                    aus, dass die Speicherdauer bis zu zwei Jahre betragen kann.</p>

                <p><strong>Verwendete Cookies: </strong>Wir verwenden auf unserer Webseite ausschließlich technisch notwendige Cookies. Diese notwendige Cookies helfen dabei, die Webseite nutzbar zu machen, indem sie Grundfunktionen wie Zugriff auf sichere Bereiche der Webseite ermöglichen. Die Webseite kann ohne diese Cookies nicht richtig funktionieren. Die von uns eingesetzten Cookies dienen ausschließlich dazu, Sie zu identifizieren und persönliche Einstellungen zu sepeichern.</p>

                {{--
                <p><strong>Allgemeine Hinweise zum Widerruf und Widerspruch (Opt-Out): </strong> Abhängig davon, ob die
                    Verarbeitung auf Grundlage einer Einwilligung oder gesetzlichen Erlaubnis erfolgt, haben Sie
                    jederzeit die Möglichkeit, eine erteilte Einwilligung zu widerrufen oder der Verarbeitung Ihrer
                    Daten durch Cookie-Technologien zu widersprechen (zusammenfassend als "Opt-Out" bezeichnet). Sie
                    können Ihren Widerspruch zunächst mittels der Einstellungen Ihres Browsers erklären, z.B., indem Sie
                    die Nutzung von Cookies deaktivieren (wobei hierdurch auch die Funktionsfähigkeit unseres
                    Onlineangebotes eingeschränkt werden kann). Ein Widerspruch gegen den Einsatz von Cookies zu Zwecken
                    des Onlinemarketings kann auch mittels einer Vielzahl von Diensten, vor allem im Fall des Trackings,
                    über die Webseiten <a href="https://optout.aboutads.info" target="_blank">https://optout.aboutads.info</a>
                    und <a href="https://www.youronlinechoices.com/"
                           target="_blank">https://www.youronlinechoices.com/</a> erklärt werden. Daneben können Sie
                    weitere Widerspruchshinweise im Rahmen der Angaben zu den eingesetzten Dienstleistern und Cookies
                    erhalten.</p>
                --}}
                <ul class="m-elements">
                    <li><strong>Verarbeitete Datenarten:</strong> Nutzungsdaten (z.B. besuchte Webseiten, Interesse an
                        Inhalten, Zugriffszeiten), Meta-/Kommunikationsdaten (z.B. Geräte-Informationen, IP-Adressen).
                    </li>
                    <li><strong>Betroffene Personen:</strong> Nutzer (z.B. Webseitenbesucher, Nutzer von
                        Onlinediensten).
                    </li>
                    <li><strong>Rechtsgrundlagen:</strong> Einwilligung (Art. 6 Abs. 1 S. 1 lit. a. DSGVO), Berechtigte
                        Interessen (Art. 6 Abs. 1 S. 1 lit. f. DSGVO).
                    </li>
                </ul>
                <h2 id="m225">Bereitstellung des Onlineangebotes und Webhosting</h2>
                <p>Um unser Onlineangebot sicher und effizient bereitstellen zu können, nehmen wir die Leistungen von
                    einem oder mehreren Webhosting-Anbietern in Anspruch, von deren Servern (bzw. von ihnen verwalteten
                    Servern) das Onlineangebot abgerufen werden kann. Zu diesen Zwecken können wir Infrastruktur- und
                    Plattformdienstleistungen, Rechenkapazität, Speicherplatz und Datenbankdienste sowie
                    Sicherheitsleistungen und technische Wartungsleistungen in Anspruch nehmen.</p>

                <p>Zu den im Rahmen der Bereitstellung des Hostingangebotes verarbeiteten Daten können alle die Nutzer
                    unseres Onlineangebotes betreffenden Angaben gehören, die im Rahmen der Nutzung und der
                    Kommunikation anfallen. Hierzu gehören regelmäßig die IP-Adresse, die notwendig ist, um die Inhalte
                    von Onlineangeboten an Browser ausliefern zu können, und alle innerhalb unseres Onlineangebotes oder
                    von Webseiten getätigten Eingaben.</p>

                <p><strong>Erhebung von Zugriffsdaten und Logfiles</strong>: Wir selbst (bzw. unser Webhostinganbieter)
                    erheben Daten zu jedem Zugriff auf den Server (sogenannte Serverlogfiles). Zu den Serverlogfiles
                    können die Adresse und Name der abgerufenen Webseiten und Dateien, Datum und Uhrzeit des Abrufs,
                    übertragene Datenmengen, Meldung über erfolgreichen Abruf, Browsertyp nebst Version, das
                    Betriebssystem des Nutzers, Referrer URL (die zuvor besuchte Seite) und im Regelfall IP-Adressen und
                    der anfragende Provider gehören.</p>

                <p>Die Serverlogfiles können zum einen zu Zwecken der Sicherheit eingesetzt werden, z.B., um eine
                    Überlastung der Server zu vermeiden (insbesondere im Fall von missbräuchlichen Angriffen,
                    sogenannten DDoS-Attacken) und zum anderen, um die Auslastung der Server und ihre Stabilität
                    sicherzustellen.</p>

                <ul class="m-elements">
                    <li><strong>Verarbeitete Datenarten:</strong> Inhaltsdaten (z.B. Eingaben in Onlineformularen),
                        Nutzungsdaten (z.B. besuchte Webseiten, Interesse an Inhalten, Zugriffszeiten),
                        Meta-/Kommunikationsdaten (z.B. Geräte-Informationen, IP-Adressen).
                    </li>
                    <li><strong>Betroffene Personen:</strong> Nutzer (z.B. Webseitenbesucher, Nutzer von
                        Onlinediensten).
                    </li>
                    <li><strong>Zwecke der Verarbeitung:</strong> Bereitstellung unseres Onlineangebotes und
                        Nutzerfreundlichkeit.
                    </li>
                    <li><strong>Rechtsgrundlagen:</strong> Berechtigte Interessen (Art. 6 Abs. 1 S. 1 lit. f. DSGVO).
                    </li>
                </ul>
                <p><strong>Eingesetzte Dienste und Diensteanbieter:</strong></p>
                <ul class="m-elements">
                    <li><strong>netcup:</strong> Leistungen auf dem Gebiet der Bereitstellung von
                        informationstechnischer Infrastruktur und verbundenen Dienstleistungen (z.B. Speicherplatz
                        und/oder Rechenkapazitäten); Dienstanbieter: netcup GmbH, Daimlerstraße 25, D-76185 Karlsruhe,
                        Deutschland; Website: <a href="https://www.netcup.de/"
                                                 target="_blank">https://www.netcup.de/</a>; Datenschutzerklärung: <a
                                href="https://www.netcup.de/kontakt/datenschutzerklaerung.php" target="_blank">https://www.netcup.de/kontakt/datenschutzerklaerung.php</a>.
                    </li>
                </ul>
                <h2 id="m17">Newsletter und elektronische Benachrichtigungen</h2>
                <p>Wir versenden Newsletter, E-Mails und weitere elektronische Benachrichtigungen (nachfolgend
                    "Newsletter“) nur mit der Einwilligung der Empfänger oder einer gesetzlichen Erlaubnis. Sofern im
                    Rahmen einer Anmeldung zum Newsletter dessen Inhalte konkret umschrieben werden, sind sie für die
                    Einwilligung der Nutzer maßgeblich. Im Übrigen enthalten unsere Newsletter Informationen zu unseren
                    Leistungen und uns.</p>

                <p>Um sich zu unseren Newslettern anzumelden, reicht es grundsätzlich aus, wenn Sie Ihre E-Mail-Adresse
                    angeben. Wir können Sie jedoch bitten, einen Namen, zwecks persönlicher Ansprache im Newsletter,
                    oder weitere Angaben, sofern diese für die Zwecke des Newsletters erforderlich sind, zu tätigen.</p>

                <p><strong>Double-Opt-In-Verfahren:</strong> Die Anmeldung zu unserem Newsletter erfolgt grundsätzlich
                    in einem sogenannte Double-Opt-In-Verfahren. D.h., Sie erhalten nach der Anmeldung eine E-Mail, in
                    der Sie um die Bestätigung Ihrer Anmeldung gebeten werden. Diese Bestätigung ist notwendig, damit
                    sich niemand mit fremden E-Mail-Adressen anmelden kann. Die Anmeldungen zum Newsletter werden
                    protokolliert, um den Anmeldeprozess entsprechend den rechtlichen Anforderungen nachweisen zu
                    können. Hierzu gehört die Speicherung des Anmelde- und des Bestätigungszeitpunkts als auch der
                    IP-Adresse. Ebenso werden die Änderungen Ihrer bei dem Versanddienstleister gespeicherten Daten
                    protokolliert.</p>

                <p><strong>Löschung und Einschränkung der Verarbeitung: </strong> Wir können die ausgetragenen
                    E-Mail-Adressen bis zu drei Jahren auf Grundlage unserer berechtigten Interessen speichern, bevor
                    wir sie löschen, um eine ehemals gegebene Einwilligung nachweisen zu können. Die Verarbeitung dieser
                    Daten wird auf den Zweck einer möglichen Abwehr von Ansprüchen beschränkt. Ein individueller
                    Löschungsantrag ist jederzeit möglich, sofern zugleich das ehemalige Bestehen einer Einwilligung
                    bestätigt wird. Im Fall von Pflichten zur dauerhaften Beachtung von Widersprüchen behalten wir uns
                    die Speicherung der E-Mail-Adresse alleine zu diesem Zweck in einer Sperrliste (sogenannte
                    "Blocklist") vor.</p>

                <p>Die Protokollierung des Anmeldeverfahrens erfolgt auf Grundlage unserer berechtigten Interessen zu
                    Zwecken des Nachweises seines ordnungsgemäßen Ablaufs. Soweit wir einen Dienstleister mit dem
                    Versand von E-Mails beauftragen, erfolgt dies auf Grundlage unserer berechtigten Interessen an einem
                    effizienten und sicheren Versandsystem.</p>

                <p><strong>Hinweise zu Rechtsgrundlagen:</strong> Der Versand der Newsletter erfolgt auf Grundlage einer
                    Einwilligung der Empfänger oder, falls eine Einwilligung nicht erforderlich ist, auf Grundlage
                    unserer berechtigten Interessen am Direktmarketing, sofern und soweit diese gesetzlich, z.B. im Fall
                    von Bestandskundenwerbung, erlaubt ist. Soweit wir einen Dienstleister mit dem Versand von E-Mails
                    beauftragen, geschieht dies auf der Grundlage unserer berechtigten Interessen. Das
                    Registrierungsverfahren wird auf der Grundlage unserer berechtigten Interessen aufgezeichnet, um
                    nachzuweisen, dass es in Übereinstimmung mit dem Gesetz durchgeführt wurde.</p>

                <p>Inhalte: Informationen zu News der Gliederung als auch des Dienstplan-Portals</p>

                <ul class="m-elements">
                    <li><strong>Verarbeitete Datenarten:</strong> Bestandsdaten (z.B. Namen, Adressen), Kontaktdaten
                        (z.B. E-Mail, Telefonnummern), Meta-/Kommunikationsdaten (z.B. Geräte-Informationen,
                        IP-Adressen).
                    </li>
                    <li><strong>Betroffene Personen:</strong> Kommunikationspartner.</li>
                    <li><strong>Zwecke der Verarbeitung:</strong> Direktmarketing (z.B. per E-Mail oder postalisch).
                    </li>
                    <li><strong>Rechtsgrundlagen:</strong> Einwilligung (Art. 6 Abs. 1 S. 1 lit. a. DSGVO), Berechtigte
                        Interessen (Art. 6 Abs. 1 S. 1 lit. f. DSGVO).
                    </li>
                    <li><strong>Widerspruchsmöglichkeit (Opt-Out):</strong> Sie können den Empfang unseres Newsletters
                        jederzeit kündigen, d.h. Ihre Einwilligungen widerrufen, bzw. dem weiteren Empfang
                        widersprechen. Einen Link zur Kündigung des Newsletters finden Sie entweder am Ende eines jeden
                        Newsletters oder können sonst eine der oben angegebenen Kontaktmöglichkeiten, vorzugswürdig
                        E-Mail, hierzu nutzen.
                    </li>
                </ul>
                <h2 id="m328">Plugins und eingebettete Funktionen sowie Inhalte</h2>
                <p>Wir binden in unser Onlineangebot Funktions- und Inhaltselemente ein, die von den Servern ihrer
                    jeweiligen Anbieter (nachfolgend bezeichnet als "Drittanbieter”) bezogen werden. Dabei kann es sich
                    zum Beispiel um Grafiken, Videos oder Stadtpläne handeln (nachfolgend einheitlich bezeichnet als
                    "Inhalte”).</p>

                <p>Die Einbindung setzt immer voraus, dass die Drittanbieter dieser Inhalte die IP-Adresse der Nutzer
                    verarbeiten, da sie ohne die IP-Adresse die Inhalte nicht an deren Browser senden könnten. Die
                    IP-Adresse ist damit für die Darstellung dieser Inhalte oder Funktionen erforderlich. Wir bemühen
                    uns, nur solche Inhalte zu verwenden, deren jeweilige Anbieter die IP-Adresse lediglich zur
                    Auslieferung der Inhalte verwenden. Drittanbieter können ferner sogenannte Pixel-Tags (unsichtbare
                    Grafiken, auch als "Web Beacons" bezeichnet) für statistische oder Marketingzwecke verwenden. Durch
                    die "Pixel-Tags" können Informationen, wie der Besucherverkehr auf den Seiten dieser Webseite,
                    ausgewertet werden. Die pseudonymen Informationen können ferner in Cookies auf dem Gerät der Nutzer
                    gespeichert werden und unter anderem technische Informationen zum Browser und zum Betriebssystem, zu
                    verweisenden Webseiten, zur Besuchszeit sowie weitere Angaben zur Nutzung unseres Onlineangebotes
                    enthalten als auch mit solchen Informationen aus anderen Quellen verbunden werden.</p>

                <p><strong>Hinweise zu Rechtsgrundlagen:</strong> Sofern wir die Nutzer um deren Einwilligung in den
                    Einsatz der Drittanbieter bitten, ist die Rechtsgrundlage der Verarbeitung von Daten die
                    Einwilligung. Ansonsten werden die Daten der Nutzer auf Grundlage unserer berechtigten Interessen
                    (d.h. Interesse an effizienten, wirtschaftlichen und empfängerfreundlichen Leistungen) verarbeitet.
                    In diesem Zusammenhang möchten wir Sie auch auf die Informationen zur Verwendung von Cookies in
                    dieser Datenschutzerklärung hinweisen.</p>

                <ul class="m-elements">
                    <li><strong>Verarbeitete Datenarten:</strong> Nutzungsdaten (z.B. besuchte Webseiten, Interesse an
                        Inhalten, Zugriffszeiten), Meta-/Kommunikationsdaten (z.B. Geräte-Informationen, IP-Adressen).
                    </li>
                    <li><strong>Betroffene Personen:</strong> Nutzer (z.B. Webseitenbesucher, Nutzer von
                        Onlinediensten).
                    </li>
                    <li><strong>Zwecke der Verarbeitung:</strong> Bereitstellung unseres Onlineangebotes und
                        Nutzerfreundlichkeit, Erbringung vertraglicher Leistungen und Kundenservice.
                    </li>
                    <li><strong>Rechtsgrundlagen:</strong> Berechtigte Interessen (Art. 6 Abs. 1 S. 1 lit. f. DSGVO).
                    </li>
                </ul>
                <p><strong>Eingesetzte Dienste und Diensteanbieter:</strong></p>
                <ul class="m-elements">
                    <li><strong>Font Awesome:</strong> Darstellung von Schriftarten und Symbolen; Dienstanbieter:
                        Fonticons, Inc. ,6 Porter Road Apartment 3R, Cambridge, MA 02140, USA; Website: <a
                                href="https://fontawesome.com/" target="_blank">https://fontawesome.com/</a>;
                        Datenschutzerklärung: <a href="https://fontawesome.com/privacy" target="_blank">https://fontawesome.com/privacy</a>.
                    </li>
                    <li><strong>Google Fonts:</strong> Wir binden die Schriftarten ("Google Fonts") des Anbieters Google
                        ein, wobei die Daten der Nutzer allein zu Zwecken der Darstellung der Schriftarten im Browser
                        der Nutzer verwendet werden. Die Einbindung erfolgt auf Grundlage unserer berechtigten
                        Interessen an einer technisch sicheren, wartungsfreien und effizienten Nutzung von Schriftarten,
                        deren einheitlicher Darstellung sowie unter Berücksichtigung möglicher lizenzrechtlicher
                        Restriktionen für deren Einbindung. Dienstanbieter: Google Ireland Limited, Gordon House, Barrow
                        Street, Dublin 4, Irland, Mutterunternehmen: Google LLC, 1600 Amphitheatre Parkway, Mountain
                        View, CA 94043, USA; Website: <a href="https://fonts.google.com/" target="_blank">https://fonts.google.com/</a>;
                        Datenschutzerklärung: <a href="https://policies.google.com/privacy" target="_blank">https://policies.google.com/privacy</a>.
                    </li>
                    <li><strong>OpenStreetMap:</strong> Wir binden die Landkarten des Dienstes "OpenStreetMap" ein, die
                        auf Grundlage der Open Data Commons Open Database Lizenz (ODbL) durch die OpenStreetMap
                        Foundation (OSMF) angeboten werden. Die Daten der Nutzer werden durch OpenStreetMap
                        ausschließlich zu Zwecken der Darstellung der Kartenfunktionen und zur Zwischenspeicherung der
                        gewählten Einstellungen verwendet. Zu diesen Daten können insbesondere IP-Adressen und
                        Standortdaten der Nutzer gehören, die jedoch nicht ohne deren Einwilligung (im Regelfall im
                        Rahmen der Einstellungen ihrer Mobilgeräte vollzogen) erhoben werden. Dienstanbieter:
                        OpenStreetMap Foundation (OSMF); Website: <a href="https://www.openstreetmap.de"
                                                                     target="_blank">https://www.openstreetmap.de</a>;
                        Datenschutzerklärung: <a href="https://wiki.openstreetmap.org/wiki/Privacy_Policy"
                                                 target="_blank">https://wiki.openstreetmap.org/wiki/Privacy_Policy</a>.
                    </li>
                </ul>

                <h2 id="rechte">Ihre Rechte</h2>
                <p>Nach der DSGVO haben Sie uns gegenüber folgende Rechte. Schreiben Sie uns dazu einfach eine E-Mail an <a
                            href="mailto:{{ env('impressum.mail') }}">{{ env('impressum.mail') }}</a>. Das ist für Sie
                    kostenlos.</p>

                <ul>
                    <li><strong>Auskunft (Art. 15 DSGVO):</strong> Sie können erfahren, ob und welche Daten wir über Sie
                        verarbeiten, und eine Kopie dieser Daten erhalten.
                    </li>
                    <li><strong>Berichtigung (Art. 16 DSGVO):</strong> Sie können falsche Daten berichtigen und unvollständige
                        Daten ergänzen lassen. Name, E-Mail-Adresse und Handynummer können Sie in Ihrem Profil auch selbst
                        ändern.
                    </li>
                    <li><strong>Löschung (Art. 17 DSGVO):</strong> Sie können verlangen, dass wir Ihre Daten löschen, soweit
                        wir sie nicht aus einem gesetzlich erlaubten Grund weiter benötigen.
                    </li>
                    <li><strong>Einschränkung der Verarbeitung (Art. 18 DSGVO):</strong> Unter bestimmten Voraussetzungen
                        können Sie verlangen, dass wir Ihre Daten nur noch speichern und nicht anderweitig verwenden.
                    </li>
                    <li><strong>Datenübertragbarkeit (Art. 20 DSGVO):</strong> Daten, die Sie uns gegeben haben und die wir
                        aufgrund einer Einwilligung oder eines Vertrags automatisiert verarbeiten, können Sie in einem
                        gängigen, maschinenlesbaren Format erhalten.
                    </li>
                    <li><strong>Widerruf einer Einwilligung (Art. 7 Abs. 3 DSGVO):</strong> Eine Einwilligung können Sie
                        jederzeit für die Zukunft widerrufen. Die Verarbeitung bis dahin bleibt rechtmäßig.
                    </li>
                </ul>

                <p><strong>Widerspruchsrecht (Art. 21 DSGVO): Verarbeiten wir Ihre Daten auf Grundlage berechtigter Interessen
                        (Art. 6 Abs. 1 S. 1 lit. f. DSGVO), können Sie aus Gründen, die sich aus Ihrer besonderen Situation
                        ergeben, jederzeit widersprechen. Der Verarbeitung für Direktwerbung können Sie jederzeit ohne
                        Angabe von Gründen widersprechen.</strong></p>

                <p><strong>Beschwerde (Art. 77 DSGVO):</strong> Sie können sich bei einer Datenschutz-Aufsichtsbehörde
                    beschweren, zum Beispiel in dem Bundesland, in dem Sie wohnen oder arbeiten oder in dem der
                    Verantwortliche seinen Sitz hat.</p>
                <p class="seal"><a href="https://datenschutz-generator.de/?l=de"
                                   title="Rechtstext von Dr. Schwenke - für weitere Informationen bitte anklicken."
                                   target="_blank" rel="noopener noreferrer nofollow">Erstellt mit kostenlosem
                        Datenschutz-Generator.de von Dr. Thomas Schwenke</a></p>

            </div>
        </div>
        <div class="pull-right top-buffer">
            <a href="/impressum">Impressum</a>
            <a href="/datenschutz">Datenschutz</a>
        </div>
    </body>
@endsection
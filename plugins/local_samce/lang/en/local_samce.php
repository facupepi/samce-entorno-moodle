<?php
/**
 * English strings for local_samce.
 *
 * @package   local_samce
 */

defined('MOODLE_INTERNAL') || die();

$string['pluginname'] = 'SAMCE';
$string['samce:viewpanel'] = 'View the SAMCE monitoring panel and launch it for a course';
$string['viewpanel'] = 'SAMCE monitoring panel';
$string['viewpanelgeneral'] = 'SAMCE panel (all my courses)';
$string['launchsecret'] = 'Launch shared secret';
$string['launchsecret_desc'] = 'Shared secret used to sign the token sent to the SAMCE panel when a teacher launches it from a course. Must match MOODLE_LAUNCH_SECRET on samce-backend exactly.';
$string['panelurl'] = 'Teacher panel callback URL';
$string['panelurl_desc'] = 'Full URL of the auth callback of this institution\'s SAMCE teacher dashboard (https://<panel>/auth/callback), where the signed launch token is sent as a query parameter. It must start with https://, except on this same computer (localhost, 127.0.0.1 or host.docker.internal). While it is empty, no teacher can open the panel.';
$string['missingsecret'] = 'The local_samce launch secret has not been configured yet (Site administration > Plugins > Local plugins > SAMCE).';
$string['missingpanelurl'] = 'The local_samce teacher panel URL has not been configured yet (Site administration > Plugins > Local plugins > SAMCE).';
$string['nocoursesavailable'] = 'There is no course where you have a teaching role with access to the SAMCE panel.';
$string['toomanycourses'] = 'You can supervise too many courses to open the general panel. Open the panel from each course, with "SAMCE monitoring panel".';
$string['backendurl'] = 'Backend events URL';
$string['backendurl_desc'] = 'Full URL of the samce-backend endpoint that receives exam attempt events (POST /sessions/moodle-event). Used server-to-server, never seen by the student. The URL of the interaction events endpoint (POST /sessions/moodle-events) is derived from this one, so it must end in /sessions/moodle-event.';
$string['backendurlinvalid'] = 'This URL will not work: it must end exactly in /sessions/moodle-event (at most one trailing slash). With any other shape, monitoring is silently disabled altogether.';
$string['urlinsecure'] = 'It must be an address starting with https://, so that the data travels encrypted. http:// is only accepted for this same computer (localhost, 127.0.0.1 or host.docker.internal).';
$string['backendurloff'] = 'With the saved address, monitoring is off on the whole site: the notice is not shown, nothing is captured and SAMCE is not told about any exam. {$a}';
$string['panelurloff'] = 'The saved address does not start with https://, so no teacher can open the panel from the site. http:// is only accepted for this same computer (localhost, 127.0.0.1 or host.docker.internal).';
$string['panelurlinsecure'] = 'The teacher panel address configured in local_samce does not start with https://, so the login is not sent. Ask the site administrator to fix it (Site administration > Plugins > Local plugins > SAMCE).';
$string['captureenabled'] = 'Capture student interaction events';
$string['captureenabled_desc'] = 'When enabled, technical signals of the student\'s interaction are recorded during an exam attempt (focus changes, typing cadence without content, mouse movement, clipboard, fullscreen and window size) and sent to SAMCE. When disabled, no event is recorded or sent.';
$string['consentnoticetitle'] = 'Monitoring notice for this exam';
$string['consentnoticebody'] = 'This exam is taken with SAMCE, a monitoring system that records technical signals of your interaction with the browser while you take it, to assist the academic evaluation process. This notice is informative and given in advance, and reading it is a condition to take this exam: the institution carries out this processing in the exercise of its evaluative function, under Argentine Law No. 25,326 on Personal Data Protection.

What is recorded: your identification on the campus (identifier and full name), the course, the exam, and the time the attempt started and was submitted. During the exam: window focus and tab visibility changes, mouse and keyboard activity (never what you type), clipboard use (only the number of characters copied or pasted, never the text), window size and fullscreen changes, the time spent on each question, connection drops and recoveries, and technical details of your device: your browser family and major version, whether the device is touch-capable, and whether it uses a fine pointer (mouse) or touch. The content of your answers is never recorded, and no camera, microphone or other device is activated.

Where the data goes: it leaves Moodle for SAMCE, an external service hosted on cloud servers, and is stored with your identity encrypted.

What is done with it: an automatic system analyses those signals and may assign alerts and a risk level to your exam, which are shown next to your name. They point to something to review: they are not a grade and do not prove misconduct, and the decision is always the teacher\'s.

Who can access it: the teachers of this course and the campus staff authorised to supervise exams, through a panel. They can download the results as a file, with your first and last name, the alerts and the risk level. That file is outside the system, under their responsibility and that of the institution.

So that anyone can check that the records were not modified, when you finish a fingerprint may be published on a public network (the Blockchain Federal Argentina): a code that does not contain your name or your data. That publication cannot be deleted.

Data controller: {$a->controller}

How long it is kept: {$a->retention}

Your rights: you can exercise your rights of access, rectification and deletion (articles 14 to 16 of Law No. 25,326) by contacting the controller above. The Agency for Access to Public Information is the oversight body of that law.

You need to have read this notice to start this exam.';
$string['consentaccept'] = 'I have read the notice and continue';
$string['consentdecline'] = 'Back';
$string['indicatortext'] = 'This exam is being monitored';
$string['taskretryexamevent'] = 'Retry an exam event notice to SAMCE';
$string['taskretryexameventfailed'] = 'Could not retry the exam event notice to SAMCE';
$string['privacy:metadata:samce_backend'] = 'The SAMCE monitoring system (samce-backend), to which the plugin sends, server to server, the start and submission of each exam attempt and the technical signals of the student\'s interaction during the attempt.';
$string['privacy:metadata:samce_backend:attemptid'] = 'The exam attempt identifier.';
$string['privacy:metadata:samce_backend:userid'] = 'The student\'s Moodle identifier (stored encrypted).';
$string['privacy:metadata:samce_backend:fullname'] = 'The student\'s full name (stored encrypted).';
$string['privacy:metadata:samce_backend:courseid'] = 'The course identifier.';
$string['privacy:metadata:samce_backend:quizid'] = 'The quiz identifier and name, its time limit and its number of questions.';
$string['privacy:metadata:samce_backend:timestamps'] = 'The time the attempt started and was submitted or abandoned.';
$string['privacy:metadata:samce_backend:interaction'] = 'Technical signals of the interaction with the browser during the attempt: focus and visibility changes, typing cadence and mouse movement without content, number of characters copied or pasted (never the text), window size and fullscreen, time per question, connection state, browser family and major version, whether the device is touch-capable, and the acceptance of the monitoring notice.';
$string['privacy:metadata:samce_panel'] = 'The SAMCE teacher dashboard, which is opened from Moodle. The plugin hands over, signed in the address, the data of the teacher who enters.';
$string['privacy:metadata:samce_panel:userid'] = 'The teacher\'s Moodle identifier.';
$string['privacy:metadata:samce_panel:username'] = 'The teacher\'s username.';
$string['privacy:metadata:samce_panel:fullname'] = 'The teacher\'s full name.';
$string['privacy:metadata:samce_panel:courses'] = 'The identifiers and names of the courses they can supervise.';
$string['restrictbrowser'] = 'Require Google Chrome on a computer';
$string['restrictbrowser_desc'] = 'When enabled, monitored exams can only be taken with Google Chrome on a computer. With another browser, or from a phone or tablet, the student receives a notice and cannot start the exam. Note: the restriction does not tell Google Chrome apart from other browsers built on the same engine (for example, Brave), which will also be admitted, and it is not an infallible control.';
$string['browserblockedtitle'] = 'Unsupported browser';
$string['browserblockedbody'] = 'This exam can only be taken with Google Chrome on a computer (not on a phone or tablet, and not with another browser).

Open this exam in Google Chrome from a computer to take it.';
$string['browserblockedback'] = 'Back';
$string['controllercontact'] = 'Data controller (for the notice)';
$string['controllercontact_desc'] = 'Who is the controller of the SAMCE database and how to contact them (institution name and an email or link). It is shown to the student in the notice before the exam, along with how to exercise the rights of access, rectification and deletion (Law 25,326, arts. 6 and 14 to 16). If left empty, the notice names the institution set below and, if that is missing too, says it has not been defined yet.';
$string['retentionnotice'] = 'Data retention period (in days)';
$string['retentionnotice_desc'] = 'Number of days the data is kept, counted from the end of the exam (for example: 90). It is shown to the student in the notice before the exam. This setting only informs: for the data to actually be deleted, the same period must be configured on the SAMCE server.';
$string['controllerdefault'] = 'the educational institution; contact details have not been defined yet: ask your teacher';
$string['controllernocontact'] = '(contact details have not been defined yet: ask your teacher)';
$string['retentiondefault'] = 'the period has not been defined yet; until then the data is kept without automatic deletion and may be used to improve the analysis system';
$string['privacy:preference:notice'] = 'The time you saw the monitoring notice of an exam attempt.';
$string['gatenoticerequired'] = 'Before taking this exam you must read the monitoring notice. Tap "Attempt quiz now" to see it and continue.';
$string['gatebrowserrequired'] = 'This exam can only be taken with Google Chrome on a computer. Open it with Google Chrome on a computer to take it.';
$string['consentaccepterror'] = 'Reading the notice could not be recorded. Check your connection and try again.';
$string['privacy:preference:start'] = 'The time you accepted the monitoring notice to start an exam attempt.';
$string['retentiondays'] = '{$a} days after the exam is finished';
$string['retentionday'] = '1 day after the exam is finished';
$string['nojsblocked'] = 'This exam requires JavaScript to be enabled. Enable it in your browser and reload the page.';
$string['tasksendcapturestatus'] = 'Tell SAMCE that an exam page was loaded without capture';
$string['tasksendcapturestatusfailed'] = 'Could not tell SAMCE that an exam page was loaded without capture';
$string['privacy:preference:page'] = 'The time the last page of an exam attempt was delivered (to know whether capture started).';
$string['privacy:preference:seen'] = 'The time event capture started on the last page of an exam attempt.';
$string['privacy:preference:alert'] = 'The time SAMCE was told that a page of an exam attempt was loaded without capture.';
$string['institutionheading'] = 'Institution';
$string['institutionheading_desc'] = 'Who uses SAMCE on this site. The teacher panel shows this information in its bar and footer, from each teacher\'s next launch. If the name is not set, the panel just says SAMCE.';
$string['institutionname'] = 'Institution name';
$string['institutionname_desc'] = 'Up to 120 characters. Without the name, the other fields are not shown. If "Data controller" is empty, the notice to the student names this institution, with its contact.';
$string['institutionurl'] = 'Institution website';
$string['institutionurl_desc'] = 'A full address starting with https://, up to 255 characters.';
$string['institutioncontact'] = 'Institution contact';
$string['institutioncontact_desc'] = 'An email address, a phone number or both, up to 200 characters.';
$string['institutionlogo'] = 'Institution logo';
$string['institutionlogo_desc'] = 'A PNG or JPG image of up to 200 KB. It is shown on the dark background of the panel\'s bar: a light version with a transparent background works best. Anyone can see this image without logging in.';
$string['institutiontoolong'] = 'Too long: it can have up to {$a} characters.';
$string['institutionlogotoobig'] = 'The image is too big: it can be up to 200 KB.';
$string['institutionlogonotimage'] = 'The file is not a PNG or JPG image.';
$string['institutionnotplain'] = 'It cannot contain < or > or line breaks.';
$string['institutionnothttps'] = 'It must be a full address starting with https://, without spaces, for example https://www.example.edu.';

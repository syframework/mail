<?php
namespace Sy\Test;

use PHPUnit\Framework\TestCase;
use PHPMailer\PHPMailer\Exception as MailerException;
use PHPMailer\PHPMailer\PHPMailer;
use Sy\Mail;
use Sy\Mail\Exception;
use Sy\Mail\Template\Html;

/**
 * Sy\Mail is a thin wrapper over PHPMailer, and every rule pinned here is what
 * an application relies on when it sends mail: the address strings are parsed
 * by PHPMailer, the plain-text alternative is derived from the HTML body, the
 * SMTP options are copied verbatim, and a PHPMailer failure is translated into
 * Sy\Mail\Exception. Nothing here opens a socket: the transport is a PHPMailer
 * subclass that records the calls instead of sending.
 */
class MailTest extends TestCase {

	public function testConstructorKeepsAScalarBody() {
		$mail = new Mail('to@example.com', 'Sujet', '<p>Bonjour</p>');

		$this->assertSame('to@example.com', $mail->getTo());
		$this->assertSame('Sujet', $mail->getSubject());
		$this->assertSame('<p>Bonjour</p>', $mail->getBody());
	}

	public function testConstructorAcceptsAStringableBody() {
		$mail = new Mail('to@example.com', 'Sujet', new Html('Bonjour'));

		$this->assertStringContainsString('Bonjour', $mail->getBody());
	}

	public function testSettersAndGetters() {
		$mail = new Mail();
		$mail->setTo('to@example.com');
		$mail->setFrom('from@example.com');
		$mail->setSubject('Sujet');
		$mail->setBody('<p>Corps</p>');

		$this->assertSame('to@example.com', $mail->getTo());
		$this->assertSame('from@example.com', $mail->getFrom());
		$this->assertSame('Sujet', $mail->getSubject());
		$this->assertSame('<p>Corps</p>', $mail->getBody());
	}

	public function testSetFromPrefixesTheName() {
		$mail = new Mail();
		$mail->setFrom('from@example.com', 'Syone');

		$this->assertSame('Syone <from@example.com>', $mail->getFrom());
	}

	public function testAddBodyAppendsStringsAndObjects() {
		$mail = new Mail('to@example.com', 'Sujet', '<p>Un</p>');
		$mail->addBody('<p>Deux</p>');
		$mail->addBody(new Html('Trois'));

		$body = $mail->getBody();
		$this->assertStringContainsString('<p>Un</p>', $body);
		$this->assertStringContainsString('<p>Deux</p>', $body);
		$this->assertStringContainsString('Trois', $body);
		$this->assertTrue(strpos($body, 'Deux') < strpos($body, 'Trois'), 'addBody() appends in call order');
	}

	public function testSetSmtpConfiguresTheTransport() {
		$mail = new Mail('to@example.com');
		$mail->setSmtp('smtp.example.com', 'user@example.com', 'secret', 'tls', 587);

		$mailer = $this->mailer($mail);
		$this->assertSame('smtp', $mailer->Mailer);
		$this->assertSame('smtp.example.com', $mailer->Host);
		$this->assertTrue($mailer->SMTPAuth);
		$this->assertSame('user@example.com', $mailer->Username);
		$this->assertSame('secret', $mailer->Password);
		$this->assertSame('tls', $mailer->SMTPSecure);
		$this->assertSame(587, $mailer->Port);
	}

	public function testSetSmtpDefaultsToSslOnPort465() {
		$mail = new Mail('to@example.com');
		$mail->setSmtp('smtp.example.com', 'user@example.com', 'secret');

		$mailer = $this->mailer($mail);
		$this->assertSame('ssl', $mailer->SMTPSecure);
		$this->assertSame(465, $mailer->Port);
	}

	public function testSetSmtpFallsBackToTheUsernameAsFrom() {
		$mail = new Mail('to@example.com');
		$mail->setSmtp('smtp.example.com', 'from@example.com', 'secret');
		$spy = $this->spy($mail);

		$mail->send();

		$this->assertSame([['from@example.com', '']], $spy->from);
	}

	public function testSetSmtpKeepsAnExplicitFrom() {
		$mail = new Mail('to@example.com');
		$mail->setFrom('contact@example.com', 'Contact');
		$mail->setSmtp('smtp.example.com', 'user@example.com', 'secret');
		$spy = $this->spy($mail);

		$mail->send();

		$this->assertSame([['contact@example.com', 'Contact']], $spy->from);
	}

	public function testSendParsesEveryAddressList() {
		$mail = new Mail('Foo <foo@example.com>, bar@example.com', 'Sujet', '<p>Bonjour</p>');
		$mail->setFrom('Baz <baz@example.com>');
		$mail->setReplyTo('Reply <reply@example.com>');
		$mail->setCc('Cc <cc@example.com>');
		$mail->setBcc('bcc@example.com');
		$spy = $this->spy($mail);

		$mail->send();

		$this->assertSame([['foo@example.com', 'Foo'], ['bar@example.com', '']], $spy->to);
		$this->assertSame([['baz@example.com', 'Baz']], $spy->from);
		$this->assertSame([['reply@example.com', 'Reply']], $spy->replyTo);
		$this->assertSame([['cc@example.com', 'Cc']], $spy->cc);
		$this->assertSame([['bcc@example.com', '']], $spy->bcc);
		$this->assertSame('Sujet', $spy->Subject);
		$this->assertSame('<p>Bonjour</p>', $spy->Body);
	}

	public function testSendWithoutFromLeavesTheSenderToPhpMailer() {
		$mail = new Mail('to@example.com', 'Sujet', '<p>Bonjour</p>');
		$spy = $this->spy($mail);

		$mail->send();

		$this->assertSame([], $spy->from);
	}

	public function testSendDerivesThePlainTextAlternative() {
		$body = '<html><head><title>Sujet</title></head><body><p>Bonjour</p><p>Merci</p></body></html>';
		$mail = new Mail('to@example.com', 'Sujet', $body);
		$spy  = $this->spy($mail);

		$mail->send();

		// The <head> is dropped, the tags are stripped and the lines trimmed:
		// strip_tags() does not insert a separator, so the two paragraphs are
		// glued together — the current output, pinned so a change is noticed.
		$this->assertSame('BonjourMerci', $spy->AltBody);
	}

	public function testSendKeepsTheExplicitPlainText() {
		$mail = new Mail('to@example.com', 'Sujet', '<p>Bonjour</p>');
		$mail->addText("Bonjour\nMerci");
		$spy = $this->spy($mail);

		$mail->send();

		$this->assertSame("Bonjour\nMerci", $spy->AltBody);
	}

	public function testSendForwardsTheAttachment() {
		$mail = new Mail('to@example.com', 'Sujet', '<p>Bonjour</p>');
		$spy  = $this->spy($mail);
		$mail->addAttachment(__FILE__, 'mail-test.php');

		$mail->send();

		$this->assertSame([['path' => __FILE__, 'name' => 'mail-test.php']], $spy->attachments);
	}

	public function testSendWrapsThePhpMailerFailure() {
		$mail = new Mail('to@example.com', 'Sujet', '<p>Bonjour</p>');
		$this->spy($mail, 'SMTP Error: Could not connect');

		try {
			$mail->send();
			$this->fail('Sy\Mail\Exception expected');
		} catch (Exception $e) {
			$this->assertSame('SMTP Error: Could not connect', $e->getMessage());
			$this->assertInstanceOf(MailerException::class, $e->getPrevious());
		}
	}

	public function testSendReturnsNothingAndSendsOnce() {
		$mail = new Mail('to@example.com', 'Sujet', '<p>Bonjour</p>');
		$spy  = $this->spy($mail);

		$this->assertNull($mail->send());
		$this->assertSame(1, $spy->sent);
	}

	/** The PHPMailer the wrapper built, read through reflection. */
	private function mailer(Mail $mail): PHPMailer {
		// setAccessible() is useless since PHP 8.1 and deprecated in 8.5; the
		// suite requires PHPUnit 13, so PHP 8.3 and later.
		return (new \ReflectionProperty(Mail::class, 'mailer'))->getValue($mail);
	}

	/** Replace the PHPMailer of the wrapper with a recorder. */
	private function spy(Mail $mail, $failure = null): SpyMailer {
		$spy = new SpyMailer($failure);
		(new \ReflectionProperty(Mail::class, 'mailer'))->setValue($mail, $spy);
		return $spy;
	}

}

/**
 * A PHPMailer that records the recipients and the message instead of handing
 * them to a transport, so the wrapper is tested without a network.
 */
class SpyMailer extends PHPMailer {

	/** @var array[] */
	public $from = [];

	/** @var array[] */
	public $replyTo = [];

	/** @var array[] */
	public $to = [];

	/** @var array[] */
	public $cc = [];

	/** @var array[] */
	public $bcc = [];

	/** @var array[] */
	public $attachments = [];

	/** @var integer */
	public $sent = 0;

	/** @var string|null */
	private $failure;

	/**
	 * @param string|null $failure Message the next send() must fail with
	 */
	public function __construct($failure = null) {
		parent::__construct(true);
		$this->failure = $failure;
	}

	public function setFrom($address, $name = '', $auto = true) {
		$this->from[] = [$address, $name];
		return true;
	}

	public function addAddress($address, $name = '') {
		$this->to[] = [$address, $name];
		return true;
	}

	public function addReplyTo($address, $name = '') {
		$this->replyTo[] = [$address, $name];
		return true;
	}

	public function addCC($address, $name = '') {
		$this->cc[] = [$address, $name];
		return true;
	}

	public function addBCC($address, $name = '') {
		$this->bcc[] = [$address, $name];
		return true;
	}

	public function addAttachment(
		$path,
		$name = '',
		$encoding = self::ENCODING_BASE64,
		$type = '',
		$disposition = 'attachment'
	) {
		$this->attachments[] = ['path' => $path, 'name' => $name];
		return parent::addAttachment($path, $name, $encoding, $type, $disposition);
	}

	public function send() {
		if ($this->failure !== null) throw new MailerException($this->failure);
		$this->sent++;
		return true;
	}

}

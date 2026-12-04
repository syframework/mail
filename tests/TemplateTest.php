<?php
namespace Sy\Test;

use PHPUnit\Framework\TestCase;
use Sy\Mail\Template\Html;

/**
 * The responsive body is a WebComponent: the class appends the rendered
 * fragments to a private body and the template file wraps them. Each test
 * asserts a fragment reaches the final HTML, because a block that is never
 * enabled ships a mail with an empty body — the failure is silent at runtime.
 */
class TemplateTest extends TestCase {

	public function testMessageIsWrappedInAParagraph() {
		$out = $this->render(new Html('Bonjour'));

		$this->assertStringContainsString('<p>Bonjour</p>', $out);
		$this->assertStringContainsString('<!doctype html>', $out);
		$this->assertStringContainsString('</html>', $out);
	}

	public function testStringableMessageIsKeptAsIs() {
		$out = $this->render(new Html(new StringableMessage()));

		// A __toString() message is dropped in verbatim, not wrapped again.
		$this->assertStringNotContainsString('<p><p>', $out);
		$this->assertStringContainsString('<p>Bonjour</p>', $out);
	}

	public function testPreheaderIsRendered() {
		$html = new Html('Bonjour');
		$html->setPreheader('Aperçu de la newsletter');

		$this->assertStringContainsString('Aperçu de la newsletter', $this->render($html));
	}

	public function testParagraphIsAppended() {
		$html = new Html('Bonjour');
		$html->addParagraph('Lorem ipsum dolor sit amet');
		$out = $this->render($html);

		$this->assertStringContainsString('Lorem ipsum dolor sit amet', $out);
		// The paragraph comes after the message.
		$this->assertTrue(strpos($out, 'Bonjour') < strpos($out, 'Lorem ipsum'));
	}

	public function testImageIsRenderedWithItsAltAndWidth() {
		$html = new Html('Bonjour');
		$html->addImage('https://example.com/a.png', 'Alt text', '120');
		$out = $this->render($html);

		$this->assertStringContainsString('src="https://example.com/a.png"', $out);
		$this->assertStringContainsString('alt="Alt text"', $out);
		$this->assertStringContainsString('width="120"', $out);
	}

	public function testImageDefaultsToTheFullWidth() {
		$html = new Html('Bonjour');
		$html->addImage('https://example.com/a.png', 'Alt text');

		$this->assertStringContainsString('width="100%"', $this->render($html));
	}

	public function testButtonIsRenderedAsALink() {
		$html = new Html('Bonjour');
		$html->addButton('Lire la suite', 'https://example.com/article');
		$out = $this->render($html);

		$this->assertStringContainsString('href="https://example.com/article"', $out);
		$this->assertStringContainsString('Lire la suite', $out);
	}

	public function testFooterLinkIsRendered() {
		$html = new Html('Bonjour');
		$html->setFooterLink('Se désinscrire', 'https://example.com/unsubscribe', 'Pas envie de nous lire ?');
		$out = $this->render($html);

		$this->assertStringContainsString('href="https://example.com/unsubscribe"', $out);
		$this->assertStringContainsString('Se désinscrire', $out);
		$this->assertStringContainsString('Pas envie de nous lire ?', $out);
	}

	public function testFooterLinkIsOptional() {
		$out = $this->render(new Html('Bonjour'));

		$this->assertStringNotContainsString('POWERED_BLOCK', $out);
		$this->assertStringNotContainsString('FOOTER_LINK_BLOCK', $out);
	}

	public function testPoweredByIsRendered() {
		$html = new Html('Bonjour');
		$html->setPoweredBy('Ma newsletter', 'https://example.com', 'Propulsé par');
		$out = $this->render($html);

		$this->assertStringContainsString('href="https://example.com"', $out);
		$this->assertStringContainsString('Ma newsletter', $out);
		$this->assertStringContainsString('Propulsé par', $out);
	}

	/**
	 * Render a template the way Sy\Mail does it: __toString(), because
	 * Sy\Mail::setBody() takes a string.
	 */
	private function render(Html $html): string {
		return $html->__toString();
	}

}

/**
 * The message argument accepts any object exposing __toString().
 */
class StringableMessage {

	public function __toString() {
		return '<p>Bonjour</p>';
	}

}

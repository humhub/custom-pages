<?php

namespace tests\codeception\unit\modules\custom_page;

use humhub\modules\custom_pages\components\PageUrlRule;
use humhub\modules\custom_pages\helpers\PageType;
use humhub\modules\custom_pages\models\CustomPage;
use humhub\modules\custom_pages\types\MarkdownType;
use tests\codeception\_support\HumHubDbTestCase;
use Yii;
use yii\web\Request;

class PageUrlTest extends HumHubDbTestCase
{
    public function _before()
    {
        parent::_before();

        $this->becomeUser('Admin');
    }

    private function createPage(?string $url): CustomPage
    {
        return new CustomPage([
            'type' => MarkdownType::ID,
            'title' => 'Test page',
            'page_content' => 'Test',
            'target' => PageType::TARGET_TOP_MENU,
            'url' => $url,
        ]);
    }

    public function testUniqueUrl()
    {
        $page = $this->createPage('my-page');
        $this->assertTrue($page->save());
        // The own URL shortcut is still valid on updating
        $this->assertTrue($page->validate());

        $otherPage = $this->createPage('my-page');
        $this->assertFalse($otherPage->validate());
        $this->assertTrue($otherPage->hasErrors('url'));

        $otherPage->url = 'my-other-page';
        $this->assertTrue($otherPage->save());
    }

    public function testNumericUrl()
    {
        $page = $this->createPage('1');
        $this->assertFalse($page->validate());
        $this->assertTrue($page->hasErrors('url'));

        $page->url = '2026-report';
        $this->assertTrue($page->validate());
    }

    public function testEmptyUrlForMultiplePages()
    {
        $this->assertTrue($this->createPage('')->save());
        $this->assertTrue($this->createPage('')->save());
        $this->assertTrue($this->createPage(null)->save());
    }

    public function testCopyPageWithUrl()
    {
        $page = $this->createPage('my-page');
        $this->assertTrue($page->save());
        // Reload to get the DB default values like the copy action does
        $page = CustomPage::findOne(['id' => $page->id]);

        $copy = $page->getContentType()->duplicate(['CustomPage' => ['title' => 'Copied page']]);

        $this->assertFalse($copy->isNewRecord);
        $this->assertEquals('my-page-' . $copy->id, $copy->url);
    }

    public function testResolveUrl()
    {
        $page = $this->createPage('my-page');
        $this->assertTrue($page->save());

        $this->assertEquals($page->id, $this->resolvePageId('p/my-page'));
        $this->assertEquals($page->id, $this->resolvePageId('p/' . $page->id));
        // MySQL casts e.g. '1abc' to 1 on comparing with an integer column
        $this->assertFalse($this->resolvePageId('p/' . $page->id . 'abc'));
    }

    private function resolvePageId(string $pathInfo)
    {
        $request = new Request();
        $request->setPathInfo($pathInfo);
        $result = (new PageUrlRule())->parseRequest(Yii::$app->urlManager, $request);

        return $result === false ? false : $result[1]['id'];
    }
}

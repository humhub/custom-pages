<?php

/**
 * @link https://www.humhub.org/
 * @copyright Copyright (c) HumHub GmbH & Co. KG
 * @license https://www.humhub.com/licences
 */

namespace custom_pages\functional;

use custom_pages\FunctionalTester;
use humhub\modules\custom_pages\models\CustomPage;
use humhub\modules\custom_pages\modules\template\elements\ContainerItem;
use humhub\modules\custom_pages\modules\template\elements\HtmlElement;
use humhub\modules\space\models\Membership;
use humhub\modules\space\models\Space;
use humhub\modules\user\models\User;
use PHPUnit\Framework\Assert;
use Yii;

class TemplateAccessCest
{
    private const EDIT = '/custom_pages/template/element-content/edit-multiple';
    private const CONTAINER = '/custom_pages/template/container-content/';

    public function testSpaceAdminCannotEditGlobalPage(FunctionalTester $I)
    {
        $I->wantTo('ensure that a Space admin cannot edit a global page with the guid of the own Space');
        $space = $this->makeSpaceAdmin('User2');
        $I->amUser2();
        $this->seeNoAccess($I, $space);
    }

    public function testSpaceAdminCannotEditPageOfOtherSpace(FunctionalTester $I)
    {
        $I->wantTo('ensure that a Space admin cannot edit a page of another Space');
        $space = $this->makeSpaceAdmin('User3');
        $this->movePageToSpace(2, Space::findOne(['id' => 2]));
        $I->amUser3();
        $this->seeNoAccess($I, $space);
    }

    public function testSpaceAdminCanEditPageOfOwnSpace(FunctionalTester $I)
    {
        $I->wantTo('ensure that a Space admin can edit a page of the own Space');
        $space = $this->makeSpaceAdmin('User1');
        $this->movePageToSpace(2, $space);
        $I->amUser1();

        $I->amOnRoute(self::EDIT, ['id' => 3, 'cguid' => $space->guid]);
        $I->seeResponseCodeIs(200);
        $I->amOnRoute(self::CONTAINER . 'structure', ['id' => 2, 'cguid' => $space->guid]);
        $I->seeResponseCodeIs(200);
        $I->amOnRoute(self::CONTAINER . 'add-item', ['templateInstanceId' => 3, 'elementContentId' => 7, 'cguid' => $space->guid]);
        $I->seeResponseCodeIs(200);
        $I->amOnRoute(self::CONTAINER . 'move-item', ['elementContentId' => 7, 'itemId' => 2, 'step' => 1, 'cguid' => $space->guid]);
        $I->seeResponseCodeIs(200);

        $I->sendAjaxPostRequest($this->url(self::CONTAINER . 'delete-item', ['cguid' => $space->guid]), ['itemId' => 4, 'elementContentId' => 7]);
        $I->seeResponseCodeIs(200);
        Assert::assertNull(ContainerItem::findOne(['id' => 4]));

        foreach ([2, 7] as $elementContentId) {
            $I->sendAjaxPostRequest($this->url('/custom_pages/template/element-content/delete-by-content', ['cguid' => $space->guid]), ['elementContentId' => $elementContentId]);
            $I->seeResponseCodeIs(200);
        }

        // The container has no own content anymore
        $I->amOnRoute(self::CONTAINER . 'create-container', ['templateInstanceId' => 3, 'elementId' => 4, 'elementContentId' => '', 'cguid' => $space->guid]);
        $I->seeResponseCodeIs(200);
    }

    public function testDeleteItemOnlyFromItsOwnElement(FunctionalTester $I)
    {
        $I->wantTo('ensure that an item is deleted only with the element it belongs to');
        $I->amAdmin();

        // Item 2 belongs to the element content 7
        $I->sendAjaxPostRequest($this->url(self::CONTAINER . 'delete-item'), ['itemId' => 2, 'elementContentId' => 6]);
        $I->seeResponseCodeIs(404);
        Assert::assertNotNull(ContainerItem::findOne(['id' => 2]));
    }

    private function seeNoAccess(FunctionalTester $I, Space $space): void
    {
        $I->amOnRoute(self::EDIT, ['id' => 3, 'cguid' => $space->guid]);
        $I->seeResponseCodeIs(403);
        foreach (['structure', 'export-instance', 'import-instance'] as $action) {
            $I->amOnRoute(self::CONTAINER . $action, ['id' => 3, 'cguid' => $space->guid]);
            $I->seeResponseCodeIs(403);
        }
        // An own template instance in the request must not give access to the foreign element
        $this->movePageToSpace(1, $space);
        $I->amOnRoute(self::EDIT, ['id' => 1, 'cguid' => $space->guid]);
        $I->seeResponseCodeIs(200);
        $I->amOnRoute(self::CONTAINER . 'add-item', ['templateInstanceId' => 1, 'elementContentId' => 7, 'cguid' => $space->guid]);
        $I->seeResponseCodeIs(403);

        $I->sendAjaxPostRequest($this->url(self::EDIT, ['id' => 3, 'cguid' => $space->guid]), ['Content' => [2 => ['content' => 'changed']]]);
        $I->seeResponseCodeIs(403);
        $I->sendAjaxPostRequest($this->url('/custom_pages/template/element-content/delete-by-content', ['cguid' => $space->guid]), ['elementContentId' => 2]);
        $I->seeResponseCodeIs(403);
        Assert::assertSame('<p>ContainerText</p>', HtmlElement::findOne(['id' => 2])?->content);
    }

    private function url(string $route, array $params = []): string
    {
        return Yii::$app->urlManager->createUrl([$route] + $params);
    }

    private function makeSpaceAdmin(string $username): Space
    {
        $space = Space::findOne(['id' => 1]);
        $userId = User::findOne(['username' => $username])->id;
        Membership::deleteAll(['user_id' => $userId]);
        $membership = new Membership(['space_id' => $space->id, 'user_id' => $userId]);
        $membership->status = Membership::STATUS_MEMBER;
        $membership->group_id = Space::USERGROUP_ADMIN;
        $membership->save(false);
        Yii::$app->cache->flush();

        return $space;
    }

    private function movePageToSpace(int $pageId, Space $space): void
    {
        CustomPage::findOne(['id' => $pageId])->content->updateAttributes(['contentcontainer_id' => $space->contentcontainer_id]);
    }
}

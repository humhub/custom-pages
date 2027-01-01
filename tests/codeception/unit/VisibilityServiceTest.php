<?php

/**
 * @link https://www.humhub.org/
 * @copyright Copyright (c) HumHub GmbH & Co. KG
 * @license https://www.humhub.com/licences
 */

namespace humhub\modules\custom_pages\tests\codeception\unit;

use humhub\modules\content\models\Content;
use humhub\modules\custom_pages\models\CustomPage;
use humhub\modules\space\models\Membership;
use humhub\modules\space\models\Space;
use humhub\modules\user\models\User;
use tests\codeception\_support\HumHubDbTestCase;

class VisibilityServiceTest extends HumHubDbTestCase
{
    public function testCustomVisibilityOfSpacePageRequiresMembership()
    {
        $space = Space::findOne(['id' => 1]);
        $user = User::findOne(['username' => 'User2']);
        $space->updateAttributes(['visibility' => Space::VISIBILITY_NONE]);
        Membership::deleteAll(['user_id' => $user->id]);

        $page = CustomPage::findOne(['id' => 1]);
        $page->content->updateAttributes(['contentcontainer_id' => $space->contentcontainer_id, 'visibility' => Content::VISIBILITY_PRIVATE, 'created_by' => 1]);
        $page->updateAttributes(['visibility' => CustomPage::VISIBILITY_CUSTOM]);

        $this->becomeUser('User2');
        $this->assertFalse(CustomPage::findOne(['id' => 1])->canView());

        $membership = new Membership(['space_id' => $space->id, 'user_id' => $user->id]);
        $membership->status = Membership::STATUS_MEMBER;
        $membership->group_id = Space::USERGROUP_MEMBER;
        $membership->save(false);
        \Yii::$app->cache->flush();
        \Yii::$app->runtimeCache->flush();

        $this->assertTrue(CustomPage::findOne(['id' => 1])->canView());
    }
}

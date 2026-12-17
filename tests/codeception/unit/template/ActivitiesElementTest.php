<?php

namespace tests\codeception\unit\modules\custom_page\template;

use humhub\modules\activity\models\Activity;
use humhub\modules\content\activities\ContentCreatedActivity;
use humhub\modules\content\models\Content;
use humhub\modules\custom_pages\modules\template\elements\ActivitiesElement;
use humhub\modules\post\models\Post;
use humhub\modules\space\activities\MemberAddedActivity;
use humhub\modules\space\models\Space;
use tests\codeception\_support\HumHubDbTestCase;
use Yii;

class ActivitiesElementTest extends HumHubDbTestCase
{
    private int $publicPostActivityId;
    private int $privateSpacePostActivityId;
    private int $privateSpaceMemberActivityId;

    protected function _before()
    {
        parent::_before();

        // User1 writes in the public Space 2 and in Space 5, which only its members can see
        $this->becomeUser('User1');
        $publicPost = new Post(Space::findOne(['id' => 2]), Content::VISIBILITY_PUBLIC, ['message' => 'Public post']);
        $this->assertTrue($publicPost->save());
        $privateSpace = Space::findOne(['id' => 5]);
        $this->assertEquals(Space::VISIBILITY_NONE, $privateSpace->visibility);
        $privateSpacePost = new Post($privateSpace, Content::VISIBILITY_PRIVATE, ['message' => 'Post of a private Space']);
        $this->assertTrue($privateSpacePost->save());
        $privateSpace->addMember(3);

        $this->publicPostActivityId = $this->findActivityId(ContentCreatedActivity::class, ['activity.content_id' => $publicPost->content->id]);
        $this->privateSpacePostActivityId = $this->findActivityId(ContentCreatedActivity::class, ['activity.content_id' => $privateSpacePost->content->id]);
        $this->privateSpaceMemberActivityId = $this->findActivityId(MemberAddedActivity::class, ['activity.contentcontainer_id' => $privateSpace->contentcontainer_id]);
    }

    private function findActivityId(string $class, array $condition): int
    {
        $activity = Activity::find()->where(['activity.class' => $class])->andWhere($condition)->orderBy(['activity.id' => SORT_DESC])->one();
        $this->assertNotNull($activity, $class);

        return $activity->id;
    }

    private function getListedActivityIds(): array
    {
        $element = new ActivitiesElement();
        $element->limit = 100;

        return array_map(fn(Activity $activity) => $activity->id, iterator_to_array($element->getItems(), false));
    }

    public function testNonMemberSeesNoActivitiesOfAPrivateSpace()
    {
        $this->becomeUser('User3');
        $ids = $this->getListedActivityIds();

        $this->assertContains($this->publicPostActivityId, $ids);
        $this->assertNotContains($this->privateSpacePostActivityId, $ids);
        $this->assertNotContains($this->privateSpaceMemberActivityId, $ids);
    }

    public function testMemberSeesTheActivitiesOfItsSpace()
    {
        $this->becomeUser('Admin');
        $ids = $this->getListedActivityIds();

        $this->assertContains($this->publicPostActivityId, $ids);
        $this->assertContains($this->privateSpacePostActivityId, $ids);
        $this->assertContains($this->privateSpaceMemberActivityId, $ids);
    }

    public function testGuestSeesOnlyPublicActivities()
    {
        Yii::$app->getModule('user')->settings->set('auth.allowGuestAccess', 1);
        $this->logout();
        $ids = $this->getListedActivityIds();

        $this->assertContains($this->publicPostActivityId, $ids);
        $this->assertNotContains($this->privateSpacePostActivityId, $ids);
        $this->assertNotContains($this->privateSpaceMemberActivityId, $ids);
    }

    public function testLimitCountsOnlyListedActivities()
    {
        Activity::updateAll(['created_at' => date('Y-m-d H:i:s', time() - 60)], ['id' => $this->publicPostActivityId]);

        $this->becomeUser('User3');
        $element = new ActivitiesElement();
        $element->limit = 1;
        $items = iterator_to_array($element->getItems(), false);

        // The newest activities belong to the private Space, the public post is older
        $this->assertCount(1, $items);
        $this->assertEquals($this->publicPostActivityId, $items[0]->id);
    }
}

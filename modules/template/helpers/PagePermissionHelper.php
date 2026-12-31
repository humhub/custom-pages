<?php

/**
 * @link https://www.humhub.org/
 * @copyright Copyright (c) HumHub GmbH & Co. KG
 * @license https://www.humhub.com/licences
 */

namespace humhub\modules\custom_pages\modules\template\helpers;

use humhub\modules\admin\permissions\ManageModules;
use humhub\modules\custom_pages\models\CustomPage;
use humhub\modules\custom_pages\permissions\ManagePages;
use Yii;

class PagePermissionHelper
{
    public static function canEdit(?CustomPage $page = null): bool
    {
        static $canEdit = [];

        $key = Yii::$app->user->id . ':' . ($page?->id ?? 0);

        if (!array_key_exists($key, $canEdit)) {
            if (Yii::$app->user->isGuest) {
                $canEdit[$key] = false;
            } else {
                // The page checks the admins of its own Space, the Space of the current request must not matter here
                $canEdit[$key] = Yii::$app->user->isAdmin()
                    || Yii::$app->user->can([ManageModules::class, ManagePages::class])
                    || $page?->canEdit()
                    || $page?->isEditor();
            }
        }

        return $canEdit[$key];
    }

    public static function canTemplate(): bool
    {
        return !Yii::$app->user->isGuest && Yii::$app->user->isAdmin();
    }
}

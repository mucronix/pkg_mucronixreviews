-- The change of a published review that waits for a moderator (since 1.3.0): the published one stays as it is until the
-- change is accepted. pending_created is set while a change waits. A table that has them already stays as it is.
ALTER TABLE `#__mucronixreviews_reviews` ADD COLUMN `pending_rating` TINYINT UNSIGNED DEFAULT NULL AFTER `moderator_modified` /** CAN FAIL **/;
ALTER TABLE `#__mucronixreviews_reviews` ADD COLUMN `pending_text` TEXT NULL AFTER `pending_rating` /** CAN FAIL **/;
ALTER TABLE `#__mucronixreviews_reviews` ADD COLUMN `pending_created` DATETIME DEFAULT NULL AFTER `pending_text` /** CAN FAIL **/;
ALTER TABLE `#__mucronixreviews_reviews` ADD KEY `idx_pending` (`pending_created`) /** CAN FAIL **/;
-- The author changed the review after the reply of the owner of the site: 1 until the reply is saved again or deleted.
ALTER TABLE `#__mucronixreviews_reviews` ADD COLUMN `reply_outdated` TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER `reply_created` /** CAN FAIL **/;

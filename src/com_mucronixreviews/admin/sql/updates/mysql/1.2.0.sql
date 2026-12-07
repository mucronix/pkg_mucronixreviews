-- When a moderator last changed the text of a review (since 1.2.0). A table that has it already stays as it is.
ALTER TABLE `#__mucronixreviews_reviews` ADD COLUMN `moderator_modified` DATETIME DEFAULT NULL AFTER `modified` /** CAN FAIL **/;

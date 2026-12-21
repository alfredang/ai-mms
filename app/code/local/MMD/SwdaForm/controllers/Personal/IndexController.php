<?php
/**
 * SWDA Personal Form (/swda-personal-form/, route mmd_swdapersonal; user request 2026-12-21): the learner's
 * details, sponsorship and "Will you use SkillsFuture Credit?", as the LMS's /enrol/<class> form. Same flow
 * as the SWDA Company Form (MMD_SwdaForm_IndexController); the fields are in MMD_SwdaForm_Helper_Data.
 */
require_once Mage::getModuleDir('controllers', 'MMD_SwdaForm') . DS . 'IndexController.php';

class MMD_SwdaForm_Personal_IndexController extends MMD_SwdaForm_IndexController
{
    protected $_kind = 'personal';
}

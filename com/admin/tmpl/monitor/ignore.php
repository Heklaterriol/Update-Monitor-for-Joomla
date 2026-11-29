<?php
\defined('_JEXEC') or die;

use Custom\Component\UpdateMonitor\Administrator\Service\Severity;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;

$e = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$r = $this->item;

if (!$r) {
    echo '<div class="alert alert-warning">' . Text::_('COM_UPDATEMONITOR_NO_DATA') . '</div>';

    return;
}

$until = '';

if ($r->ignore_until) {
    $until = HTMLHelper::_('date', $r->ignore_until, 'Y-m-d');
}
?>
<form action="<?php echo Route::_('index.php?option=com_updatemonitor&task=action.ignore'); ?>" method="post" name="adminForm" id="adminForm" class="form-validate" style="max-width:640px">
    <h2 class="h4"><?php echo Text::_('COM_UPDATEMONITOR_IGNORE_TITLE'); ?></h2>
    <p>
        <strong><?php echo $e($r->name); ?></strong> (<?php echo $e($r->type_label); ?>)<br>
        <?php echo $e($r->installed_version); ?> → <?php echo $e($r->available_version); ?>
        <?php echo $r->severity !== '' ? Severity::badge($r->severity) : ''; ?>
    </p>

    <div class="mb-3">
        <label class="form-label" for="um-note"><?php echo Text::_('COM_UPDATEMONITOR_IGNORE_NOTE'); ?></label>
        <input class="form-control" type="text" id="um-note" name="note" maxlength="255" value="<?php echo $e($r->ignore_note); ?>">
    </div>
    <div class="mb-3">
        <label class="form-label" for="um-until"><?php echo Text::_('COM_UPDATEMONITOR_IGNORE_UNTIL'); ?></label>
        <input class="form-control" type="date" id="um-until" name="until" value="<?php echo $e($until); ?>" min="<?php echo $e(gmdate('Y-m-d', time() + 86400)); ?>">
        <div class="form-text"><?php echo Text::_('COM_UPDATEMONITOR_IGNORE_UNTIL_HINT'); ?></div>
    </div>

    <input type="hidden" name="id" value="<?php echo (int) $r->id; ?>">
    <input type="hidden" name="return" value="updates">
    <?php echo HTMLHelper::_('form.token'); ?>
    <button type="submit" class="btn btn-primary"><?php echo Text::_('COM_UPDATEMONITOR_IGNORE_SAVE'); ?></button>
    <a class="btn btn-outline-secondary" href="<?php echo Route::_('index.php?option=com_updatemonitor&view=monitor&layout=updates'); ?>"><?php echo Text::_('COM_UPDATEMONITOR_IGNORE_CANCEL'); ?></a>
</form>

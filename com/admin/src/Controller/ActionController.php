<?php

namespace Custom\Component\UpdateMonitor\Administrator\Controller;

\defined('_JEXEC') or die;

use Custom\Component\UpdateMonitor\Administrator\Service\Monitor;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Router\Route;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

class ActionController extends BaseController
{
    private function guard(): void
    {
        $this->checkToken('request');

        if (!$this->app->getIdentity()->authorise('core.admin', 'com_updatemonitor')) {
            throw new \RuntimeException(Text::_('COM_UPDATEMONITOR_MSG_NOT_AUTHORISED'), 403);
        }
    }

    /** The id comes from the request: it must belong to an existing history entry. */
    private function requireUpdate(int $id): void
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $q  = $db->getQuery(true)->select('COUNT(*)')->from($db->quoteName('#__updatemonitor_updates'))
            ->where($db->quoteName('id') . ' = :id')->bind(':id', $id, ParameterType::INTEGER);

        if ($id < 1 || (int) $db->setQuery($q)->loadResult() === 0) {
            throw new \RuntimeException(Text::_('COM_UPDATEMONITOR_NO_DATA'), 404);
        }
    }

    private function back(string $layout = 'default', string $msg = '', string $type = 'message'): void
    {
        $this->setRedirect(Route::_('index.php?option=com_updatemonitor&view=monitor&layout=' . $layout, false), $msg, $type);
    }

    public function ignore(): void
    {
        $this->guard();

        $id    = $this->input->getInt('id');
        $this->requireUpdate($id);
        $note  = mb_substr(trim(strip_tags((string) $this->input->getString('note', ''))), 0, 255);
        $until = trim((string) $this->input->getString('until', ''));
        $sql   = null;
        $form  = Route::_('index.php?option=com_updatemonitor&view=monitor&layout=ignore&id=' . $id, false);

        if ($until !== '') {
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $until) || strtotime($until) === false) {
                $this->setRedirect($form, Text::_('COM_UPDATEMONITOR_MSG_IGNORE_BADDATE'), 'error');

                return;
            }

            $sql = Factory::getDate($until . ' 23:59:59', (string) $this->app->get('offset', 'UTC'))->toSql();

            if (strtotime($sql . ' UTC') <= time()) {
                $this->setRedirect($form, Text::_('COM_UPDATEMONITOR_MSG_IGNORE_PAST'), 'error');

                return;
            }
        }

        $monitor = Monitor::create();
        $monitor->store()->update('#__updatemonitor_updates', [
            'id' => $id, 'ignored' => 1, 'ignore_note' => $note, 'ignore_until' => $sql,
        ], true);
        $monitor->store()->log('ignore', 'Update ignored (ID ' . $id . ')' . ($sql ? ' until ' . $until : '') . ($note !== '' ? ': ' . $note : ''));

        $this->back($this->input->getCmd('return', 'updates'), Text::_('COM_UPDATEMONITOR_MSG_IGNORED'));
    }

    public function unignore(): void
    {
        $this->guard();

        $id      = $this->input->getInt('id');
        $this->requireUpdate($id);
        $monitor = Monitor::create();
        $monitor->store()->update('#__updatemonitor_updates', ['id' => $id, 'ignored' => 0, 'ignore_note' => '', 'ignore_until' => null], true);
        $monitor->store()->log('ignore', 'Update un-ignored (ID ' . $id . ')');

        $this->back($this->input->getCmd('return', 'updates'), Text::_('COM_UPDATEMONITOR_MSG_UNIGNORED'));
    }

    public function clearlog(): void
    {
        $this->guard();
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $db->setQuery('DELETE FROM ' . $db->quoteName('#__updatemonitor_log'))->execute();
        Monitor::create()->store()->log('cleanup', 'Activity log cleared manually');
        $this->back('log', Text::_('COM_UPDATEMONITOR_MSG_LOG_CLEARED'));
    }

    public function check(): void
    {
        $this->guard();
        [$text, $type] = Monitor::flash(Monitor::create()->run('manual'));
        $this->back('default', $text, $type);
    }

    public function testchannels(): void
    {
        $this->guard();
        $res = Monitor::create()->notifier()->testChannels();

        if (!$res) {
            $this->back('default', Text::_('COM_UPDATEMONITOR_MSG_TESTCHAN_NONE'), 'warning');

            return;
        }

        $ok   = array_keys(array_filter($res));
        $fail = array_keys(array_filter($res, static fn ($v) => !$v));
        $msg  = $ok ? Text::sprintf('COM_UPDATEMONITOR_MSG_TESTCHAN_OK', implode(', ', $ok)) : '';
        $msg .= $fail ? ' ' . Text::sprintf('COM_UPDATEMONITOR_MSG_TESTCHAN_FAIL', implode(', ', $fail)) : '';
        $this->back('default', trim($msg), $fail ? 'warning' : 'message');
    }

    public function testmail(): void
    {
        $this->guard();
        $n = Monitor::create()->notifier()->sendTest();
        $this->back('default', $n > 0 ? Text::sprintf('COM_UPDATEMONITOR_MSG_TESTMAIL_SENT', $n) : Text::_('COM_UPDATEMONITOR_MSG_TESTMAIL_FAILED'), $n > 0 ? 'message' : 'error');
    }
}

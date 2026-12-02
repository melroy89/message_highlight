<?php

/**
* @version 2.1
* @author Cor Bosman (cor@roundcu.be)
*/

class message_highlight extends rcube_plugin
{
  const PLUGIN_VERSION = '4.1.0';

  public static function info()
  {
    return array(
      'name' => 'message_highlight',
      'vendor' => 'Melroy van den Berg',
      'version' => self::PLUGIN_VERSION,
      'license' => 'GPL-2.0',
      'uri' => 'https://github.com/melroy89/message_highlight',
    );
  }

  public $task = 'mail|settings';
  private $rc;
  private $prefs;
  private $config;

  public function init()
  {
    $this->rc = rcube::get_instance();

    if ($this->rc->task === 'settings') {

      $this->add_texts('localization/', array('deleteconfirm'));

      $this->add_hook('preferences_list', array($this, 'mh_preferences'));
      $this->add_hook('preferences_save', array($this, 'mh_save'));
      $this->add_hook('preferences_sections_list',array($this, 'mh_preferences_section'));

      $this->include_script('colorpicker/mColorPicker.js');

      $this->register_action('plugin.mh_add_row', array($this, 'mh_add_row'));
    } elseif ($this->rc->task === 'mail') {
      $this->add_hook('storage_init', array($this, 'storage_init'));
      $this->add_hook('messages_list', array($this, 'mh_highlight'));
    }

    $this->include_script('message_highlight.js');
    $this->load_config();

    $skin_path = $this->local_skin_path();
    $this->include_stylesheet("$skin_path/message_highlight.css");
    if ($skin_path === 'skins/elastic' && $this->rc->task === 'mail') {
      $this->rc->output->set_env('mh_elastic', true);
      $this->rc->output->set_env('mh_edge', (bool) $this->rc->config->get('message_highlight_edge', false));
    }


  }

  /**
   * add the CC header to fetched headers
   *
   * @param $p
   * @return mixed
   */
  function storage_init($p)
  {
    $p['fetch_headers'] = trim(($p['fetch_headers'] ?? '') . ' ' . 'CC');
    return($p);
  }


  /**
   * add highlight data to messages
   *
   * @param $p
   * @return mixed
   */
  function mh_highlight($p)
  {
    $this->prefs = array_merge($this->rc->config->get('message_highlight', array()), $this->rc->config->get('message_highlight_default', array()));

    // dont loop over all messages if we dont have any highlights or no msgs
    if(!count($this->prefs) or !isset($p['messages']) or !is_array($p['messages'])) return $p;
    
    // loop over all messages and add highlight color to each message
    foreach($p['messages'] as $message) {
      foreach ($this->prefs as $rule) {
        if ($rule['header'] === 'unread') {
          $message->list_flags['extra_flags']['plugin_mh_unread'] ??= $rule['color'];
        } elseif ($this->matches_rule($message, $rule)) {
          $message->list_flags['extra_flags']['plugin_mh_color'] = $rule['color'];
          break;
        }
      }
    }
    return($p);
  }


  private function matches_rule($message, $rule) {
    $header = $message->{$rule['header']} ?? '';
    $operator = $rule['operator'] ?? 'contains';
    if ($operator === 'contains') {
      return mb_stripos(rcube_mime::decode_header($header), $rule['input'], 0, 'UTF-8') !== false;
    }
    if (!in_array($rule['header'], ['from', 'to', 'cc'], true)) {
      return false;
    }

    $expected = mb_strtolower(trim($rule['input']), 'UTF-8');
    foreach (rcube_mime::decode_address_list($header, null, true, null, true) as $address) {
      $address = mb_strtolower($address, 'UTF-8');
      if ($operator === 'address' && $address === $expected) {
        return true;
      }
      $at = strrpos($address, '@');
      if ($operator === 'domain' && $at !== false && substr($address, $at + 1) === $expected) {
        return true;
      }
    }
    return false;
  }

  // user preferences
  function mh_preferences($args) {
    if($args['section'] == 'mh_preferences') {
      $this->add_texts('localization/', false);

      $args['blocks']['mh_preferences'] =  array(
        'options' => array(array('content' => rcube_utils::rep_specialchars_output($this->gettext('mh_priority')))),
        'name'    => rcube_utils::rep_specialchars_output($this->gettext('mh_title'))
        );

      if ($this->local_skin_path() === 'skins/elastic') {
        $edge = new html_checkbox(array('name' => '_mh_edge', 'value' => '1', 'id' => 'mh_edge'));
        $args['blocks']['mh_preferences']['options'][] = array(
          'content' => html::div('mh_edge_setting', $edge->show($this->rc->config->get('message_highlight_edge', false) ? '1' : '0')
            . html::label('mh_edge', $this->gettext('mh_edge')))
        );
      }
      $i = count($args['blocks']['mh_preferences']['options']);
      $prefs = $this->rc->config->get('message_highlight', array());

      foreach($prefs as $p) {
        $args['blocks']['mh_preferences']['options'][$i++] = array(
          'content' => $this->mh_get_form_row($p['header'], $p['input'] ?? '', $p['color'], true, $p['operator'] ?? 'contains')
        );
      }

      // no rows yet, add 1 empty row
      if(!$prefs) {
        $args['blocks']['mh_preferences']['options'][$i] = array(
          'content' => 	$this->mh_get_form_row()
          );
      }
    }

    return($args);
  }

  function mh_add_row() {
    $this->rc->output->command('plugin.mh_receive_row', array('row' => $this->mh_get_form_row()));
  }

  // create a form row
  function mh_get_form_row($header = 'from', $input = '', $color = '#ffffff', $delete = false, $operator = 'contains') {

    // header select box
    $header_select = new html_select(array('name' => '_mh_header[]', 'class' => 'rcmfd_mh_header form-control custom-select pretty-select'));
    $header_select->add(rcube_utils::rep_specialchars_output($this->gettext('subject')), 'subject');
    $header_select->add(rcube_utils::rep_specialchars_output($this->gettext('from')), 'from');
    $header_select->add(rcube_utils::rep_specialchars_output($this->gettext('to')), 'to');
    $header_select->add(rcube_utils::rep_specialchars_output($this->gettext('cc')), 'cc');

    $header_select->add(rcube_utils::rep_specialchars_output($this->rc->gettext('unread')), 'unread');

    $operator_select = new html_select([
      'name' => '_mh_operator[]',
      'class' => 'mh_operator form-control custom-select',
      'aria-label' => $this->gettext('mh_match_type'),
    ]);
    foreach (['contains', 'address', 'domain'] as $match_type) {
      $operator_select->add($this->gettext('mh_' . $match_type), $match_type);
    }

    // input field
    $input = new html_inputfield([
      'name' => '_mh_input[]',
      'class' => 'rcmfd_mh_input form-control',
      'type' => 'text',
      'autocomplete' => 'off',
      'value' => $input,
      'data-contains-example' => $this->gettext('mh_contains_example'),
    ]);

    // color box
    $color = html::tag('input', array('id' => uniqid() ,'name' => '_mh_color[]', 'class' => 'mh_color_input', 'value' => $color, 'data-text' => 'hidden', 'data-hex' => 'true'));

    $delete_button = html::tag('input', [
      'class' => 'button mh_delete btn btn-outline-secondary',
      'type' => 'button',
      'value' => $this->gettext('mh_delete'),
      'title' => $this->gettext('mh_delete_description'),
    ]);
    $add_button = html::tag('input', [
      'class' => 'button mh_add btn btn-outline-secondary',
      'type' => 'button',
      'value' => $this->gettext('mh_add'),
      'title' => $this->gettext('mh_add_description'),
    ]);

    $move_buttons = '';
    foreach (['up' => '↑', 'down' => '↓'] as $direction => $arrow) {
      $label = $this->gettext('mh_' . $direction);
      $move_buttons .= html::tag('button', [
        'type' => 'button',
        'class' => 'btn btn-outline-secondary mh_' . $direction,
        'title' => $label,
        'aria-label' => $label,
      ], $arrow);
    }

    $content = html::div('mh_preferences_row flex-wrap',
      html::div('mh_priority_controls', $move_buttons) .
      html::div('', $header_select->show($header)) .
      html::div('ml-3 mh_operator_control', $operator_select->show($operator)) .
      html::span(['class' => 'mh_subject_operator', 'style' => $header === 'subject' ? '' : 'display: none'],
        rcube_utils::rep_specialchars_output($this->gettext('mh_contains'))) .
      html::div('ml-3 mh_match_value', $input->show()) .
      html::div('ml-3 mh_swatch_group',
        html::span('mh_color', rcube_utils::rep_specialchars_output($this->gettext('mh_color'))) . ' ' . $color) .
      html::div('ml-3 mh_rule_actions', $delete_button . ' ' . $add_button)
    );

    return($content);
  }

  // add a section to the preferences tab
  function mh_preferences_section($args) {
    $this->add_texts('localization/', false);
    $args['list']['mh_preferences'] = array(
      'id'      => 'mh_preferences',
      'section' => rcube_utils::rep_specialchars_output($this->gettext('mh_title'))
      );
    return($args);
  }

  // save preferences
  function mh_save($args) {
    if($args['section'] != 'mh_preferences') return;

    // Validate raw values before Roundcube can clean invalid UTF-8 into an empty rule.
    $fields = ['_mh_header', '_mh_input', '_mh_color', '_mh_operator'];
    foreach ($fields as $field) {
      if (!array_key_exists($field, $_POST)) {
        continue;
      }
      if (!is_array($_POST[$field])) {
        return $this->save_error($args, 'headererror');
      }
      foreach ($_POST[$field] as $value) {
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) {
          return $this->save_error($args, 'headererror');
        }
      }
    }

    $headers = rcube_utils::get_input_value('_mh_header', rcube_utils::INPUT_POST, true);
    $inputs = rcube_utils::get_input_value('_mh_input', rcube_utils::INPUT_POST, true);
    $colors = rcube_utils::get_input_value('_mh_color', rcube_utils::INPUT_POST, true);
    $operators = rcube_utils::get_input_value('_mh_operator', rcube_utils::INPUT_POST, true);

    if ($headers === null && $inputs === null && $colors === null) {
      $headers = $inputs = $colors = [];
    }

    if (!is_array($headers) || !is_array($inputs) || !is_array($colors)
        || count($headers) !== count($inputs) || count($headers) !== count($colors)) {
      return $this->save_error($args, 'headererror');
    }

    if ($operators !== null && (!is_array($operators) || count($operators) !== count($headers))) {
      return $this->save_error($args, 'headererror');
    }

    $prefs = [];
    foreach ($headers as $key => $header) {
      $input = $inputs[$key] ?? null;
      $color = $colors[$key] ?? null;
      if (!is_string($header) || !is_string($input) || !is_string($color)) {
        return $this->save_error($args, 'headererror');
      }
      $operator = $operators === null ? 'contains' : ($operators[$key] ?? null);
      if (!in_array($operator, ['contains', 'address', 'domain'], true)
          || ($operator !== 'contains' && !in_array($header, ['from', 'to', 'cc'], true))) {
        return $this->save_error($args, 'headererror');
      }
      if ($operator !== 'contains') {
        $input = trim($input);
        $email = $operator === 'domain' ? 'scope@' . $input : $input;
        if (!rcube_utils::check_email($email, false)) {
          return $this->save_error($args, 'invalidmatch');
        }
      }
      if ($header === 'unread') {
        $input = '';
      } elseif ($input === '') {
        continue;
      }
      if (!in_array($header, ['subject', 'from', 'to', 'cc', 'unread'], true)) {
        return $this->save_error($args, 'headererror');
      }
      if (!preg_match('/^#(?:[0-9a-f]{3,4}|[0-9a-f]{6})$/iD', $color)) {
        return $this->save_error($args, 'invalidcolor');
      }
      $prefs[] = array('header' => $header, 'input' => $input, 'color' => $color, 'operator' => $operator);
    }

    if ($this->local_skin_path() === 'skins/elastic') {
      $args['prefs']['message_highlight_edge'] = rcube_utils::get_input_value('_mh_edge', rcube_utils::INPUT_POST) === '1';
    }
    $args['prefs']['message_highlight'] = $prefs;
    return($args);
  }

  private function save_error($args, $label) {
    $args['abort'] = true;
    $args['result'] = false;
    $args['message'] = 'message_highlight.' . $label;
    return $args;
  }
}

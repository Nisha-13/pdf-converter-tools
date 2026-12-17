<?php
require_once('fpdf.php');
require_once(__DIR__ . '/../../fpdi/src/autoload.php'); // adjust path if needed

use setasign\Fpdi\Fpdi;

class FPDF_Protection extends Fpdi
{
    var $encrypted = false;
    var $Uvalue;
    var $Ovalue;
    var $Pvalue;
    var $enc_obj_id;

    function SetProtection($permissions = array(), $user_pass = '', $owner_pass = null)
    {
        $options = array('print' => 4, 'modify' => 8, 'copy' => 16, 'annot-forms' => 32);
        $protection = 192;

        foreach ($permissions as $permission) {
            if (!isset($options[$permission]))
                $this->Error('Incorrect permission: ' . $permission);
            $protection += $options[$permission];
        }

        $this->encrypted = true;
        $this->Uvalue = md5($user_pass);
        $this->Ovalue = md5($owner_pass ?? uniqid());
        $this->Pvalue = -$protection + 1;
    }

    function _puttrailer()
    {
        parent::_puttrailer();
        if ($this->encrypted) {
            $this->_newobj();
            $this->enc_obj_id = $this->n;
            $this->_put('<< /Filter /Standard /V 1 /R 2 /O (' . $this->Ovalue . ') /U (' . $this->Uvalue . ') /P ' . $this->Pvalue . ' >>');
            $this->_put('endobj');
        }
    }

    function _putresources()
    {
        parent::_putresources();
        if ($this->encrypted) {
            $this->_newobj();
            $this->_put('<< /Encrypt ' . $this->enc_obj_id . ' 0 R >>');
            $this->_put('endobj');
        }
    }
}

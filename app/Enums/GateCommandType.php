<?php

namespace App\Enums;

enum GateCommandType: string
{
    case OpenGate = 'OPEN_GATE';
    case CloseGate = 'CLOSE_GATE';
    case DisplayMessage = 'DISPLAY_MESSAGE';
    case DisplayPaymentQr = 'DISPLAY_PAYMENT_QR';
    case ResetDevice = 'RESET_DEVICE';
    case GetDeviceStatus = 'GET_DEVICE_STATUS';
}

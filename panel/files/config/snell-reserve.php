<?php
// Enable writes only after every reader and worker understands the reserve.
return ['enabled'=>env('XSE_RECEIPT_RESERVE',false)];

#!/bin/sh
/opt/alt/php86/usr/bin/php /home/sishs/apis.gestsis.ch/artisan dbs:sapeurs-actif-status
/opt/alt/php86/usr/bin/php /home/sishs/apis.gestsis.ch/artisan dbs:formater-sapeurs
/opt/alt/php86/usr/bin/php /home/sishs/apis.gestsis.ch/artisan dbs:iban-statut
# php artisan schedule:run

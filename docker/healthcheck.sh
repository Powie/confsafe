#!/bin/sh
# Health check of the production image. Only the web role serves HTTP; queue
# and scheduler are healthy while their process runs (Docker restarts them).
role="$(cat /tmp/confsafe-role 2>/dev/null || echo web)"

if [ "$role" = "web" ]; then
    exec php -r 'exit(@file_get_contents("http://127.0.0.1/up") === false ? 1 : 0);'
fi

exit 0

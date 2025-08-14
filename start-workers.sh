#!/bin/bash

# Start 4 queue workers
for i in {1..4}
do
    php artisan queue:work --tries=3 --timeout=90 &
done

# Keep the container running
wait

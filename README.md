Docker 3-Tier PHP Scheduler

This project is a simple yet complete 3-Tier Web Application designed to demonstrate how to build, deploy, and manage background tasks using Docker Compose. The application acts as an internet health-checker or scheduler, automatically "pinging" external URLs on a set schedule.

The entire application is broken down into three separate, independent services (containers), which is the core concept of microservices and tiered architecture.

🎯 Project Purpose and Architecture

This is a 3-Tier Application, meaning the core functions are separated into three logical layers:

Tier

Service (Container)

Role & Analogy

1. Data Tier

db (MySQL:8.0)

The Vault: This container is responsible only for storing persistent information. It securely holds all scheduled tasks, run times, and execution history.

2. Presentation Tier

web (PHP/Apache)

The Front Desk: This container runs the web server and the user interface. It allows you to enter a URL and frequency, which it saves to the db. It never runs the actual tasks itself.

3. Application Tier

worker (Cron)

The Executor: This container runs every minute, checks the db for tasks that are due, and executes the actual business logic (making the HTTP request/cURL call). It is completely independent of the web interface.

🚀 Getting Started (Step-by-Step for New Users)

You only need Docker installed to run this entire application locally.

Prerequisites

Docker & Docker Compose: Ensure you have the Docker desktop application or the Docker Engine/CLI installed.

Setup and Launch

Clone the Repository:

git clone [https://github.com/iamsajjadhaider/docker-3-tier-php-scheduler.git](https://github.com/iamsajjadhaider/docker-3-tier-php-scheduler.git)
cd docker-3-tier-php-scheduler


Create Environment File (.env):
You must create a file named .env in your project's root folder to securely store database credentials. The container services will read this file when they start.

Example .env Content:

MYSQL_DATABASE=appdb
MYSQL_USER=phpuser
MYSQL_PASSWORD=secretpassword
MYSQL_ROOT_PASSWORD=rootsecret


Handle Persistent Log File Conflict (Crucial Step!)
To avoid a common Docker error where a container cannot mount a file because a folder already exists, we must ensure the log file is created correctly first.

# Remove any conflicting directory (if it exists)
sudo rm -rf scheduler_log.txt
# Create the empty file
touch scheduler_log.txt
# Give it wide permissions so the container can write to it
sudo chmod 666 scheduler_log.txt


Build and Run All Three Containers:
The command below uses the docker-compose.yml file to build the images and start the services in the background (-d).

docker compose up --build -d


💻 Using the Application

1. Web Interface (Presentation Tier)

Access the front-end to schedule tasks:

URL: http://localhost:8080

2. Monitoring the Worker (Application Tier)

The magic happens in the worker container. It runs every minute. You can watch the results in real-time on your command line:

tail -f scheduler_log.txt


Expected Output: You will see a log entry every 60 seconds confirming the worker is checking the database for new tasks. When a task is due, it will log the cURL execution.

🧹 Cleanup Commands

When you are done, use these commands to stop and remove all resources created by this project:

Goal

Command

Caution

Stop & Remove Containers

docker compose down

Keeps your database data volume.

Stop, Remove, & Delete Data

docker compose down -v

DELETES ALL data in the MySQL volume (db_data). Use only when certain.

pipeline {

    agent {
        label 'aithentic-jenkins-agent01'
    }

    triggers {
        bitbucketPush()
    }

    options {
        buildDiscarder(logRotator(numToKeepStr: '10'))
        disableConcurrentBuilds()
        timeout(time: 1, unit: 'HOURS')
        timestamps()
    }

    environment {
        ECR_REGISTRY = "323500295462.dkr.ecr.us-east-2.amazonaws.com"
        ECR_ACCOUNT_ID = "323500295462"
        ECR_REGION = "us-east-2"
        S3_BUCKET = 'app-configs-aithentic'
        S3_PREFIX = 'app-envs'
        AWS_REGION = "us-east-2"
        IMAGE_REPO_NAME = "aithentic-web"
        IMAGE_REPO_NAME_QUEUE = "aithentic-webqueue"

    }

    stages {

        stage('CheckOut') {
            steps {
                script {
                    checkout scm
                    COMMIT_ID = sh(script: "git rev-parse --short HEAD", returnStdout: true).trim()
                }
            }
        }
        
        stage('Run DB Migrations') {
    when {
        anyOf {
            expression { env.GIT_BRANCH == 'Dev' || env.GIT_BRANCH == 'QA' }
        }
    }
    steps {
        script {
            // Define environment suffix dynamically based on the branch name
            def branchLower = env.GIT_BRANCH.toLowerCase()
            def envFile = ".env-${branchLower}-migration"

            echo "Using migration file: ${envFile}"

            // Download the environment-specific migration file and rename it to .env
            sh """
                aws s3 cp s3://${S3_BUCKET}/${S3_PREFIX}/${envFile} .env
                echo "${envFile} downloaded as .env"
            """

            echo "Running migrations for ${env.APP_ENV} environment..."

            // Install dependencies
            sh '''
                mkdir -p bootstrap/cache storage/framework/views
                composer install --no-interaction --prefer-dist
                composer dump-autoload
            '''

            // Run migrations
            sh 'php artisan migrate'

            // Cleanup
            sh '''
                rm -f .env
                echo ".env removed after migration stage"
            '''
        }
    }
}

        
        
        stage('Download Env file from S3') {
            steps {
                script {
                    sh "aws s3 cp s3://${S3_BUCKET}/${S3_PREFIX}/.env  ."
                }
            }
        }

stage('Run PHPUnit and Prepare Coverage') {
   when {
        anyOf {
            expression { env.GIT_BRANCH == 'Dev' }
        }
    }
    steps {
        script {
            sh '''
                php artisan optimize

                php artisan config:clear
                php artisan config:cache

               # Ensure views are cleared and compiled
                php artisan view:clear



                # Run PHPUnit with code coverage
                vendor/bin/phpunit --exclude-group vendor --testsuite=Unit --coverage-clover=coverage.xml
                ls -la .
            '''
        }
    }
}


        stage('Sonar Scan') {
            when {
                anyOf {
                    expression { env.GIT_BRANCH == 'Dev' }
                }
            }
            steps {
                script {
                    def branchName = env.BRANCH_NAME
                    echo "Branch Name: ${branchName}"
                    withSonarQubeEnv(installationName:'SonarQube',credentialsId: 'SonarQube') {
                       sh '/opt/sonar-scanner/bin/sonar-scanner -Dsonar.projectKey=Core-web-New -Dsonar.sources=. -Dsonar.branch.name=${branchName} -Dsonar.exclusions=app/Http/Controllers/api/v1/**,app/Http/Controllers/api/v7/**,app/Services/v1/**,app/Services/v7/**,app/Services/Traits/v1/**,app/Services/Traits/v7/**,app/Events/v1/**,app/Events/v7/**,app/Jobs/v1/**,app/Jobs/v7/**,routes/api/v1.php,routes/api/v7.php,Dockerfile,Dockerfile.queue,aithentic-*.yaml,packages/**,database/**,bootstrap/**,vendor/** -Dsonar.php.coverage.reportPaths=./coverage.xml'

                    }
                }
            }
        }

        stage('Quality Gate') {
            when {
                anyOf {
                    expression { env.GIT_BRANCH == 'Dev' }
                }
            }
            steps {
                timeout(time: 300, unit: 'SECONDS') {
                    script {
                        def qg = waitForQualityGate()
                        if (qg.status != 'OK') {
                            error "Pipeline aborted due to quality gate failure: ${qg.status}"
                        }
                    }
                }
            }
        }

        stage('Login to AWS ECR') {
            steps {
                script {
                    sh "aws ecr get-login-password --region ${ECR_REGION} | docker login --username AWS --password-stdin ${ECR_ACCOUNT_ID}.dkr.ecr.${ECR_REGION}.amazonaws.com"
                }
            }
        }

        stage('Build and Push Docker Images') {
            parallel {
                stage('Build aithentic-web Image') {
                    steps {
                        script {
                            sh "docker build --no-cache -t ${IMAGE_REPO_NAME}:${env.BUILD_NUMBER}-${COMMIT_ID} -f Dockerfile ."
                            sh "docker tag ${IMAGE_REPO_NAME}:${env.BUILD_NUMBER}-${COMMIT_ID} ${ECR_REGISTRY}/${IMAGE_REPO_NAME}:${env.BUILD_NUMBER}-${COMMIT_ID}"
                            sh "docker push ${ECR_REGISTRY}/${IMAGE_REPO_NAME}:${env.BUILD_NUMBER}-${COMMIT_ID}"

                        }
                    }
                }

                stage('Build aithentic-webqueue Image') {
                    steps {
                        script {
                            sh "docker build --no-cache -t ${IMAGE_REPO_NAME_QUEUE}:${env.BUILD_NUMBER}-${COMMIT_ID} -f Dockerfile.queue ."
                            sh "docker tag ${IMAGE_REPO_NAME_QUEUE}:${env.BUILD_NUMBER}-${COMMIT_ID} ${ECR_REGISTRY}/${IMAGE_REPO_NAME_QUEUE}:${env.BUILD_NUMBER}-${COMMIT_ID}"
                            sh "docker push ${ECR_REGISTRY}/${IMAGE_REPO_NAME_QUEUE}:${env.BUILD_NUMBER}-${COMMIT_ID}"

                        }
                    }
                }
            }
        }

        stage('Replace Image Tag') {
            when {
        anyOf {
            expression {
                env.GIT_BRANCH == 'Dev' || env.GIT_BRANCH == 'QA' || env.GIT_BRANCH == 'devops' || env.GIT_BRANCH == 'uat' || env.GIT_BRANCH == 'preprod' || env.GIT_BRANCH == 'master'
            }
        }
    }
    steps {
        script {
            def branchName = env.BRANCH_NAME
            echo "Branch Name: ${branchName}"

            def environmentName = ''
            if (branchName == 'Dev') {
                environmentName = 'dev'
            } else if (branchName == 'QA') {
                environmentName = 'qa'
            } else if (branchName == 'uat') {
                environmentName = 'uat'
            } else if (branchName == 'devops') {
                environmentName = 'research'
            } else if (branchName == 'preprod') {
                environmentName = 'pp'
            } else if (branchName == 'master') {
                environmentName = 'prod'
            }
            else {
                environmentName = 'default'
            }

            echo "Environment Name: ${environmentName}"

            // Update tags for aithentic-api.yaml
            def kubernetesYamlApi = 'aithentic-api.yaml'
            def yamlContentApi = readFile(kubernetesYamlApi)
            yamlContentApi = yamlContentApi.replaceAll(/\$\{image\}/, "${ECR_REGISTRY}/${IMAGE_REPO_NAME}:${env.BUILD_NUMBER}-${COMMIT_ID}").replaceAll(/\$\{env\}/, "${environmentName}")
            writeFile(file: kubernetesYamlApi, text: yamlContentApi)
            echo "Image Tag for API Updated Successfully!"
            sh "cat ${kubernetesYamlApi}"

            // Update tags for aithentic-api.yaml
            def kubernetesYamlJob = 'aithentic-jobs.yaml'
            def yamlContentJob = readFile(kubernetesYamlJob)
            yamlContentJob = yamlContentJob.replaceAll(/\$\{image\}/, "${ECR_REGISTRY}/${IMAGE_REPO_NAME}:${env.BUILD_NUMBER}-${COMMIT_ID}").replaceAll(/\$\{env\}/, "${environmentName}")
            writeFile(file: kubernetesYamlJob, text: yamlContentJob)
            echo "Image Tag for JOB Updated Successfully!"
            sh "cat ${kubernetesYamlJob}"

            // Update tags for aithentic-queue.yaml based on branch name
            def kubernetesYamlQueue = ''
            if (branchName == 'preprod' || branchName == 'master') {
                kubernetesYamlQueue = 'aithentic-queue-02.yaml'
            } else {
                kubernetesYamlQueue = 'aithentic-queue-01.yaml'
            }

            def yamlContentQueue = readFile(kubernetesYamlQueue)
            yamlContentQueue = yamlContentQueue.replaceAll(/\$\{image\}/, "${ECR_REGISTRY}/${IMAGE_REPO_NAME_QUEUE}:${env.BUILD_NUMBER}-${COMMIT_ID}").replaceAll(/\$\{env\}/, "${environmentName}")
            writeFile(file: kubernetesYamlQueue, text: yamlContentQueue)
            echo "Image Tag for Queue Updated Successfully!"
            sh "cat ${kubernetesYamlQueue}"

            // Remove images
            sh "docker rmi ${ECR_REGISTRY}/${IMAGE_REPO_NAME}:${env.BUILD_NUMBER}-${COMMIT_ID}"
            sh "docker rmi ${ECR_REGISTRY}/${IMAGE_REPO_NAME_QUEUE}:${env.BUILD_NUMBER}-${COMMIT_ID}"

        }
    }
}


        stage('Deploy to Kubernetes') {
    when {
        anyOf {
            expression {
                env.GIT_BRANCH == 'Dev' || env.GIT_BRANCH == 'QA' || env.GIT_BRANCH == 'devops' || env.GIT_BRANCH == 'uat' || env.GIT_BRANCH == 'preprod' || env.GIT_BRANCH == 'master'
            }
        }
    }
    steps {
        script {
            if (env.GIT_BRANCH == 'preprod' || env.GIT_BRANCH == 'master') {
                        sh "kubectl apply -f aithentic-api.yaml --kubeconfig ~/.kube/prod-config"
						sh "kubectl apply -f aithentic-queue-02.yaml --kubeconfig ~/.kube/prod-config"
                        sh "kubectl apply -f aithentic-jobs.yaml --kubeconfig ~/.kube/prod-config"
                    } else {
                        sh "kubectl apply -f aithentic-api.yaml"
                        sh "kubectl apply -f aithentic-queue-01.yaml"
                        sh "kubectl apply -f aithentic-jobs.yaml"
                    }
        }
    }
}

    }

    post {
        always {
            echo 'Workspace cleaned successfully!'
            script {
                def buildUrl = env.BUILD_URL
                def buildNumber = env.BUILD_NUMBER
                def buildLog

                try {
                    buildLog = readFile("${env.BUILD_URL}consoleText")
                } catch (Exception e) {
                    buildLog = "Error reading build log: ${e.message}"
                }

                def emailBody = """<p>Hello Team,</p>
                                   <p>This is an automated email notification from Jenkins.</p>
                                   <p>Build Details:</p>
                                   <ul>
                                       <li>Job Name: ${env.JOB_NAME}</li>
                                       <li>Build Number: ${buildNumber}</li>
                                       <li>Build Status: ${currentBuild.currentResult}</li>
                                       <li>Build URL: <a href='${buildUrl}'>${buildUrl}</a></li>
                                   </ul>
                                   <p>Build Log:</p>
                                   <pre>${buildLog}</pre>
                                   <p>Regards,<br>Jenkins</p>"""

                emailext body: emailBody,
                         subject: "${env.JOB_NAME} - Build #${buildNumber} - ${currentBuild.currentResult}",
                         to: 'narendra.gaddam@aithentic.com,vishwajeet.mallan@aithentic.com'
            }
        }
        success {
            echo "Pipeline executed successfully!"
        }
        failure {
            echo "Pipeline execution failed!"
        }
    }
}

import paramiko

hostname = "ssh-peboro.alwaysdata.net"
username = "peboro"
password = "E27PAEKuecX4_g:"

client = paramiko.SSHClient()
client.set_missing_host_key_policy(paramiko.AutoAddPolicy())

try:
    client.connect(hostname, username=username, password=password, timeout=20)
    print("SSH Connected!")
    
    # Exécuter une commande artisan ou une requête SQL pour lister les utilisateurs
    cmd = "cd www/elearning-platform/elearning/backend && php8.4 artisan tinker --execute='print_r(App\\Models\\User::all([\"name\", \"email\", \"role\", \"matricule\"])->toArray())'"
    stdin, stdout, stderr = client.exec_command(cmd)
    
    print("\n--- Users in Database ---")
    print(stdout.read().decode())
    print("--- Errors ---")
    print(stderr.read().decode())
    
except Exception as e:
    print("Error:", e)
finally:
    client.close()

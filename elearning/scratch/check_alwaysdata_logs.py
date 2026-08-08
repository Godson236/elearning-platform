import paramiko

hostname = "ssh-peboro.alwaysdata.net"
username = "peboro"
password = "E27PAEKuecX4_g:"

client = paramiko.SSHClient()
client.set_missing_host_key_policy(paramiko.AutoAddPolicy())

try:
    client.connect(hostname, username=username, password=password, timeout=20)
    print("SSH Connected!")
    
    # 1. Lister les fichiers dans le dossier admin/logs pour trouver les erreurs Apache/PHP
    print("\n--- Listing admin logs directory ---")
    stdin, stdout, stderr = client.exec_command("ls -la /home/peboro/admin/logs/ /home/peboro/admin/log/ 2>/dev/null")
    print(stdout.read().decode())
    
    # 2. Vérifier et réparer les permissions des dossiers storage et bootstrap/cache de Laravel
    print("\n--- Repairing folder permissions for Laravel ---")
    commands = [
        "chmod -R 777 www/elearning-platform/elearning/backend/storage",
        "chmod -R 777 www/elearning-platform/elearning/backend/bootstrap/cache",
        "ls -la www/elearning-platform/elearning/backend/storage"
    ]
    
    for cmd in commands:
        print(f"Executing: {cmd}")
        stdin, stdout, stderr = client.exec_command(cmd)
        print("STDOUT:", stdout.read().decode())
        print("STDERR:", stderr.read().decode())
        
except Exception as e:
    print("Error:", e)
finally:
    client.close()

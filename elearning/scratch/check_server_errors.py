import paramiko

hostname = "ssh-peboro.alwaysdata.net"
username = "peboro"
password = "E27PAEKuecX4_g:"

client = paramiko.SSHClient()
client.set_missing_host_key_policy(paramiko.AutoAddPolicy())

try:
    client.connect(hostname, username=username, password=password, timeout=20)
    print("SSH Connected!")
    
    # 1. Lister les fichiers dans les dossiers de log
    print("\n--- Listing log files ---")
    stdin, stdout, stderr = client.exec_command("find /home/peboro/admin/logs/ -type f")
    log_files = stdout.read().decode().strip().split('\n')
    print("Found log files:", log_files)
    
    # 2. Afficher la fin de chaque fichier de log s'ils existent
    for log_file in log_files:
        if not log_file:
            continue
        print(f"\n--- Last 20 lines of: {log_file} ---")
        stdin, stdout, stderr = client.exec_command(f"tail -n 20 {log_file}")
        print(stdout.read().decode())
        
except Exception as e:
    print("Error:", e)
finally:
    client.close()

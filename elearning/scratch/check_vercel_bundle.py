import urllib.request
import re

url = "https://elearning-platform-self-theta.vercel.app/assets/index-6T8y_qLC.js"
try:
    print(f"Downloading {url}...")
    code = urllib.request.urlopen(url).read().decode('utf-8')
    
    # Trouver toutes les chaînes contenant http et api
    matches = re.findall(r'[\'"][^\'"]*http[^\'"]*api[^\'"]*[\'"]', code)
    print("Found matches with http and api:", matches)
    
    # Trouver tout ce qui contient "localhost"
    localhost_matches = re.findall(r'[\'"][^\'"]*localhost[^\'"]*[\'"]', code)
    print("Found matches with localhost:", localhost_matches)
    
except Exception as e:
    print("Error:", e)

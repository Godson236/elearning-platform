<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Certificat</title>
    <style>
        @page { margin: 0; }
        body {
            font-family: 'Helvetica', sans-serif;
            margin: 0;
            padding: 0;
            background: #f7f5ef;
        }
        .frame {
            border: 14px solid #1e3a5f;
            margin: 20px;
            padding: 60px;
            position: relative;
            height: 600px;
        }
        .inner-border {
            position: absolute;
            top: 12px; left: 12px; right: 12px; bottom: 12px;
            border: 2px solid #c9a227;
            height: 572px;
        }
        .content { text-align: center; margin-top: 30px; }
        .eyebrow {
            letter-spacing: 6px;
            color: #c9a227;
            font-size: 14px;
            font-weight: bold;
        }
        h1 {
            font-size: 40px;
            color: #1e3a5f;
            margin: 10px 0 0 0;
            font-family: Georgia, 'Times New Roman', serif;
        }
        .subtitle { color: #555; font-size: 15px; margin-top: 10px; }
        .name {
            font-size: 32px;
            color: #1e3a5f;
            font-family: Georgia, 'Times New Roman', serif;
            margin: 25px 0 5px 0;
            border-bottom: 1px solid #c9a227;
            display: inline-block;
            padding-bottom: 8px;
        }
        .course {
            font-size: 20px;
            color: #333;
            margin-top: 20px;
        }
        .course strong { color: #1e3a5f; }
        .meta-table {
            margin-top: 100px;
            width: 100%;
            border-collapse: collapse;
        }
        .meta-table td {
            font-size: 12px;
            color: #777;
            border-top: 1px solid #999;
            padding-top: 8px;
        }
    </style>
</head>
<body>
    <div class="frame">
        <div class="inner-border"></div>
        <div class="content">
            <div class="eyebrow">CERTIFICAT DE RÉUSSITE</div>
            <h1>Plateforme E-Learning</h1>
            <div class="subtitle">Ce certificat est décerné à</div>
            <div class="name">{{ $user->name }}</div>
            <div class="course">
                pour avoir complété avec succès le cours<br>
                <strong>« {{ $course->title }} »</strong>
            </div>

            <table class="meta-table">
                <tr>
                    <td style="text-align: left; width: 50%;">
                        N° d'enregistrement : {{ $certificate->certificate_number }}
                    </td>
                    <td style="text-align: right; width: 50%;">
                        Délivré le : {{ $certificate->issued_at->format('d/m/Y') }}
                    </td>
                </tr>
            </table>
        </div>
    </div>
</body>
</html>

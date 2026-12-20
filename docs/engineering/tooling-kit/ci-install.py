"""Render the qualification workflow's checkpoint admission and exact restore."""
from pathlib import Path

from diagrams import Cluster, Diagram, Edge, Node

font = 'DejaVu Sans'
with Diagram('Shared tooling CI: checkpoint and exact restore\nExisting implementation · c645889e',
             filename=str(Path(__file__).with_suffix('')), show=False, direction='TB',
             graph_attr={'pad': '0.3', 'fontsize': '18', 'fontname': font, 'splines': 'polyline',
                         'labelloc': 't', 'ranksep': '0.48'},
             node_attr={'shape': 'box', 'style': 'rounded', 'fixedsize': 'false', 'fontsize': '13',
                        'fontname': font, 'labelloc': 'c', 'height': '0.55', 'margin': '0.15,0.1'},
             edge_attr={'fontsize': '11', 'fontname': font, 'style': 'dotted'}):
    with Cluster('Agent OS caller · tooling-kit-qualification.yml', graph_attr={'fontname': font}):
        select = Node('checkpoint.sh select\nCheck checkout, run and artifact\nRead prior jobs only if artifact is absent', nodeid='select')
        hold = Node('Hold: restore the original\nDo not resolve or install', nodeid='hold')
        resolve = Node('setup.sh resolve\nVerify immutable pilot kit metadata', nodeid='resolve')
        save = Node('checkpoint.sh save + upload-artifact\nStore exact selection with run and subject', nodeid='save')
        download = Node('download-artifact\nFetch the original by artifact ID', nodeid='download')
        load = Node('checkpoint.sh load\nMatch repository, run and checkout', nodeid='load')
        probe = Node('Qualification probe: setup.sh restore\nRequired capability unavailable\nRefuse before install; outputs stay empty', nodeid='probe')
        install = Node('action.yml → setup.sh restore\nRecheck saved kit, platform proof and requirements', nodeid='install')
    private = Node('Private job store\ninstall-tooling --exact; discover exact pair\nNo active default', nodeid='private')
    outputs = Node('Caller receives verified selection, pair,\nidentity and job-local launcher', nodeid='outputs')

    select >> Edge(label='1a. Unclear evidence or missing\ncompleted selection') >> hold
    select >> Edge(label='1b. Absent on attempt 1 or\nall prior attempts failed early') >> resolve
    select >> Edge(label='1c. One valid original artifact') >> download
    resolve >> Edge(label='2a. Save new selection') >> save
    save >> Edge(label='3a. Read local checkpoint') >> load
    download >> Edge(label='3b. Read original checkpoint') >> load
    load >> Edge(label='4. Probe with saved selection') >> probe
    probe >> Edge(label='5. Expected refusal confirmed;\nrestore the same selection') >> install
    install >> Edge(label='6. Verified setup and provider archives') >> private
    private >> Edge(label='7. Discovery matches recorded proof') >> outputs
    legend = Node('Dotted arrow: runtime step or data handoff\nOther stop conditions: see the source trace.', nodeid='legend')
    outputs >> Edge(style='invis') >> legend
